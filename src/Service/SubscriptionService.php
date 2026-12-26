<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\ChangeableSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\PostponableSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\ReturnAwareSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionChangeRequest;
use c975L\PaymentBundle\Contract\SubscriptionCheckoutRequest;
use c975L\PaymentBundle\Contract\SubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionNotification;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionPeriod;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Email\ShopNotifierInterface;
use c975L\PaymentBundle\Email\SubscriptionEmailSender;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Event\SubscriptionConfirmedEvent;
use c975L\PaymentBundle\Event\SubscriptionOpeningEvent;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Security\SubscriptionReference;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

// Takes a member's subscription out, keeps its row in step with the provider and records each period paid as an order. The provider is the truth: every notification reads the subscription back from it and writes it over the row, so replays and events out of order change nothing
class SubscriptionService implements SubscriptionCheckerInterface
{
    // How many days before a yearly renewal the member is reminded they may stop it, mid-way through the one to three months art. L 215-1 of the French consumer code asks, so a pass run late still lands inside
    public const int RENEWAL_NOTICE_DAYS = 45;

    // How far a charge may be put off: Stripe refuses past 730 days, one kept for the time the call takes
    public const int LONGEST_POSTPONEMENT_DAYS = 729;

    // The nearest start of a checkout put off by time already paid: Stripe asks for 48 hours at least
    private const string SHORTEST_DEFERRAL = '+49 hours';

    // The metadata listing what already put a charge off, read back from the provider so a replay changes nothing
    private const string POSTPONED = 'postponed';

    // The longest value Stripe keeps in a metadata
    private const int METADATA_LENGTH = 500;

    /** @var array<string, list<string>> */
    private array $activeOffers = [];

    /** @var array<string, int> */
    private array $counts = [];

    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly SubscriptionOfferRegistry $offerRegistry,
        private readonly PaymentGatewayRegistry $gatewayRegistry,
        private readonly PaymentTestModeInterface $testMode,
        private readonly BasketService $basketService,
        private readonly SubscriptionEmailSender $emailSender,
        private readonly EntityManagerInterface $entityManager,
        private readonly LockFactory $lockFactory,
        private readonly LoggerInterface $logger,
        private readonly ConfigServiceInterface $configService,
        private readonly InAppStoreRegistry $storeRegistry,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ShopNotifierInterface $shopNotifier,
    ) {
    }

    // Opens the provider's checkout for an offer: where to send the member. With $startNow, the waiver of the right of withdrawal was ticked and the first period is charged at once; without, it is opened and charged once that right has run out. With a reference, the subscription pays for that thing of the site rather than for the member, the caller having checked they may (see SubscriptionController)
    /**
     * @param array<string, string> $metadata what the site wants back with SubscriptionConfirmedEvent, the bundle's own entries winning
     *
     * @throws \InvalidArgumentException   for an offer or a period not on sale, or one already held
     * @throws PaymentUnavailableException when no provider able to charge on a cadence holds its keys
     */
    public function subscribe(UserInterface $user, string $email, string $offerId, SubscriptionInterval $interval, ?string $locale, string $successUrl, string $cancelUrl, ?string $reference = null, ?string $referenceLabel = null, bool $startNow = true, array $metadata = []): string
    {
        $offer = $this->offerRegistry->get($offerId);
        $amount = $offer?->amountFor($interval);
        if (null === $offer || null === $amount) {
            throw new \InvalidArgumentException(sprintf('No subscription "%s" is sold by the %s', $offerId, $interval->value));
        }

        $this->guardNotHeld($user, $offer, $reference);

        // Counted from the last minute the checkout may be paid
        $startsAt = $startNow ? null : WithdrawalPeriod::endOf(new \DateTimeImmutable('+1 hour'));

        // Time the site sold already runs first, whichever ends last putting the start off
        $opening = new SubscriptionOpeningEvent($user, $offer, $interval, $reference);
        $this->eventDispatcher->dispatch($opening);
        $paidUntil = $opening->getStartsAt();
        $prepaid = null !== $paidUntil && $paidUntil > ($startsAt ?? new \DateTimeImmutable());
        if ($prepaid) {
            $startsAt = max($paidUntil, new \DateTimeImmutable(self::SHORTEST_DEFERRAL));
        }

        $checkout = $this->gateway()->createSubscriptionCheckout(new SubscriptionCheckoutRequest(
            $this->currency(),
            $offer->name($locale),
            $amount,
            $interval,
            $successUrl,
            $cancelUrl,
            $email,
            [
                'offer' => $offer->id,
                'interval' => $interval->value,
                'user' => (string) $user->getId(),
                'email' => $email,
                'locale' => (string) $locale,
                // One or the other: the waiver ticked on the form that leads here (see SubscriptionController), or the start put off
                'withdrawal_waived' => $startNow ? (string) time() : '',
                'starts_at' => (string) $startsAt?->getTimestamp(),
                'test' => $this->testMode->isEnabled() ? '1' : '0',
                // A Stripe account several sites share sends every site the others' events: the site that opened it is the one that keeps it
                'site' => $this->site(),
                'reference' => (string) $reference,
                'reference_label' => mb_substr((string) $referenceLabel, 0, 120),
            ] + $metadata,
            $startsAt,
            $prepaid,
        ));

        return $checkout->url;
    }

    // Writes what a provider's notification says over the subscription's row, created on its first event, and records the period it paid. Held under a lock on the subscription: Stripe sends its events at once and out of order
    public function apply(SubscriptionNotification $notification): void
    {
        $state = $notification->state;
        $lock = $this->lock($state->gateway, $state->subscriptionId);

        try {
            $subscription = $this->subscriptionRepository->findOneByGatewayId($state->gateway, $state->subscriptionId) ?? $this->create($state);
            if (null === $subscription) {
                return;
            }

            $wasRunning = $subscription->getStatus()->grantsAccess();
            if (!$wasRunning && SubscriptionStatus::fromGateway($state->status)->grantsAccess()) {
                $this->confirm($state, $subscription);
            } else {
                $this->writeState($state, $subscription);
            }

            $this->record($subscription, $notification);
            $this->tell($subscription, $notification, $wasRunning);
        } finally {
            $lock->release();
        }
    }

    // Confirms a subscription as its member comes back from the checkout, without waiting for the webhook, which brings the same thing. The provider answers, not the url, and only about the member's own; a failure is logged, the webhook confirming on its own. The caller redirects to its url without "session_id", so a page reloaded asks nothing again
    public function confirmReturn(Request $request, UserInterface $user): void
    {
        $gateway = $this->findGateway();
        if (!$gateway instanceof ReturnAwareSubscriptionGatewayInterface) {
            return;
        }

        try {
            $notification = $gateway->readSubscriptionReturn($request);
            if (null !== $notification && (string) $user->getId() === ($notification->state->metadata['user'] ?? '')) {
                $this->apply($notification);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Subscription return could not be confirmed', ['error' => $exception->getMessage()]);
        }
    }

    // Stops the renewal at the end of the period paid, what the member asks from their account: the period paid stays open to its end. One not started yet ends at once, uncharged, its member told so in writing. Held under the lock of its notifications, those it brings waiting for it
    public function cancel(Subscription $subscription): void
    {
        $gateway = $this->gatewayOf($subscription);
        $lock = $this->lock($subscription->getGateway(), $subscription->getGatewaySubscriptionId());

        try {
            // Read again under the lock, a double click finding it ended
            $this->entityManager->refresh($subscription);
            if (SubscriptionStatus::Canceled === $subscription->getStatus()) {
                return;
            }

            $waiting = $subscription->isWaiting();
            $this->writeState($gateway->cancelSubscription($subscription->getGatewaySubscriptionId(), !$waiting), $subscription);
            if ($waiting) {
                $this->emailSender->canceled($subscription, $this->offerRegistry->get($subscription->getOffer()));
            }
        } finally {
            $lock->release();
        }
    }

    // Whether its next charge can be put off: running and up to date, started, and charged by a provider able to, which no store is
    public function isPostponable(Subscription $subscription): bool
    {
        return $subscription->isHeld()
            && !$subscription->isWaiting()
            && SubscriptionStatus::PastDue !== $subscription->getStatus()
            && null !== $this->postponableGatewayOf($subscription);
    }

    // Puts its next charge off by that many days, paid otherwise or given; a negative number brings it back, to tomorrow at the earliest. $reference names what the days come from (an order's number), the same one never counting twice: days taken back go under one of their own. False when it cannot be put off, or not that far yet. Takes the lock of its notifications, so never called from a listener of SubscriptionConfirmedEvent, which holds it
    /** @throws \InvalidArgumentException for a malformed reference; whatever the provider refuses goes up as it is, nothing being changed */
    public function postpone(Subscription $subscription, int $days, string $reference): bool
    {
        if (!SubscriptionReference::isValid($reference)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a reference', $reference));
        }

        $id = $subscription->getGatewaySubscriptionId();
        $lock = $this->lock($subscription->getGateway(), $id);

        try {
            $this->entityManager->refresh($subscription);
            $gateway = $this->isPostponable($subscription) ? $this->postponableGatewayOf($subscription) : null;
            if (null === $gateway) {
                return false;
            }

            // The date is counted from the provider's, the row being as old as its last notification
            $state = $gateway->readSubscription($id);
            $applied = array_values(array_filter(explode(',', $state->metadata[self::POSTPONED] ?? '')));
            if (!\in_array($reference, $applied, true)) {
                $chargeAt = $this->postponedTo($state, $days);
                if (null === $chargeAt) {
                    return false;
                }

                $state = $gateway->postponeSubscription($id, $chargeAt, [self::POSTPONED => self::latest([...$applied, $reference])]);
            }

            $this->writeState($state, $subscription);

            return true;
        } finally {
            $lock->release();
        }
    }

    // Brings forward the start of a subscription put off by time paid ahead, that time being taken back: never before tomorrow nor the end of a right of withdrawal kept, never later than it was. The member is written the new day, the first e-mail having promised no charge before the other one, unless they stopped it, no charge being to announce. True once done or nothing earlier being possible, getStartsAt() telling the day; false for one not waiting for paid time. Takes the lock of its notifications, as postpone() does
    /** @throws \Exception when the provider refuses, nothing being changed */
    public function bringForward(Subscription $subscription, \DateTimeImmutable $startsAt): bool
    {
        $id = $subscription->getGatewaySubscriptionId();
        $lock = $this->lock($subscription->getGateway(), $id);

        try {
            $this->entityManager->refresh($subscription);
            $gateway = $subscription->isHeld() && $subscription->isWaiting() ? $this->postponableGatewayOf($subscription) : null;
            if (null === $gateway) {
                return false;
            }

            $state = $gateway->readSubscription($id);
            $chargeAt = $this->broughtForwardTo($state, $subscription, $startsAt);
            if (null !== $chargeAt) {
                $state = $gateway->postponeSubscription($id, $chargeAt, ['starts_at' => (string) $chargeAt]);
            }

            // Read from the provider even when nothing moved, a row left behind by a transaction undone keeping a paid subscription closed
            $subscription->setStartsAt(self::moment($state->metadata['starts_at'] ?? '') ?? $subscription->getStartsAt());
            $this->writeState($state, $subscription);
            if (null !== $chargeAt && !$subscription->isCancelAtPeriodEnd()) {
                $this->emailSender->deferred($subscription, $this->offerRegistry->get($subscription->getOffer()));
            }

            return SubscriptionStatus::Trialing === $subscription->getStatus() || $subscription->grantsAccess();
        } finally {
            $lock->release();
        }
    }

    // What moving a subscription to another offer or period would charge now, in cents, negative for a credit, nothing while time is paid ahead
    /**
     * @throws \InvalidArgumentException   for an offer or a period it cannot be moved to
     * @throws PaymentUnavailableException when its provider moves no subscription
     */
    public function previewChange(Subscription $subscription, string $offerId, SubscriptionInterval $interval): int
    {
        $gateway = $this->changeableGatewayOf($subscription);
        $request = $this->changeRequest($subscription, $offerId, $interval);

        return null === $request->chargeAt ? $gateway->previewSubscriptionChange($subscription->getGatewaySubscriptionId(), $request) : 0;
    }

    // The day of the next charge once moved to that offer or period, for time paid ahead, null when the change is charged at once
    /** @throws \InvalidArgumentException for an offer or a period it cannot be moved to */
    public function changeDate(Subscription $subscription, string $offerId, SubscriptionInterval $interval): ?\DateTimeImmutable
    {
        return self::date($this->changeRequest($subscription, $offerId, $interval)->chargeAt);
    }

    // Whether moving to that offer waits for the time paid ahead to run out: it costs less, and what is paid is not given back
    public function waitsForPaidDays(Subscription $subscription, SubscriptionOffer $offer): bool
    {
        if ($offer->id === $subscription->getOffer() || !$this->isPaidAhead($subscription)) {
            return false;
        }

        $current = $this->offerRegistry->get($subscription->getOffer());

        return null === $current || $offer->yearlyValue() < $current->yearlyValue();
    }

    // Moves a running subscription to another offer or period at once, the member having waived their right of withdrawal again. Held under the lock of its notifications, those the change brings waiting for it
    /**
     * @throws \InvalidArgumentException   for an offer or a period it cannot be moved to
     * @throws PaymentUnavailableException when its provider moves no subscription
     */
    public function change(Subscription $subscription, string $offerId, SubscriptionInterval $interval): void
    {
        $gateway = $this->changeableGatewayOf($subscription);
        $lock = $this->lock($subscription->getGateway(), $subscription->getGatewaySubscriptionId());

        try {
            // Read again under the lock, a double click finding the change made
            $this->entityManager->refresh($subscription);
            $state = $gateway->changeSubscription($subscription->getGatewaySubscriptionId(), $this->changeRequest($subscription, $offerId, $interval));
            $subscription->setWithdrawalWaived(new \DateTimeImmutable());
            $this->writeState($state, $subscription);
            $this->activeOffers = $this->counts = [];
        } finally {
            $lock->release();
        }
    }

    // The provider's page where the member changes their card and reads their charges
    public function portalUrl(Subscription $subscription, string $returnUrl): string
    {
        return $this->gatewayOf($subscription)->createCustomerPortalUrl($subscription->getGatewayCustomerId(), $returnUrl);
    }

    // Ends at once every subscription of an account being deleted: nobody is charged for an account that no longer exists. A failure is logged and the next one tried, the deletion going on. One taken out in a store is stopped there alone, by the member
    public function cancelAllOf(UserInterface $user): void
    {
        foreach ($this->subscriptionRepository->findNotCanceledOf($user) as $subscription) {
            // The address goes with the account, nothing being sent any more to whoever held it
            $subscription->setEmail(null)->setLocale(null);
            if ($this->isFromStore($subscription)) {
                $this->entityManager->flush();
                continue;
            }

            try {
                $this->writeState($this->gatewayOf($subscription)->cancelSubscription($subscription->getGatewaySubscriptionId(), false), $subscription);
            } catch (\Throwable $exception) {
                $this->entityManager->flush();
                $this->logger->critical('Subscription {id} of a deleted account could not be canceled: {error}', ['id' => $subscription->getGatewaySubscriptionId(), 'error' => $exception->getMessage()]);
            }
        }
    }

    // Whether the member pays a running subscription, or one about to start, for themselves or for a reference, a test one never counting
    public function hasRunning(UserInterface $user): bool
    {
        return array_any($this->subscriptionRepository->findByUser($user), static fn (Subscription $subscription): bool => $subscription->isHeld());
    }

    // Reminds the yearly members their subscription renews soon and how to stop it, once per period: the number of reminders sent
    public function notifyRenewals(\DateTimeImmutable $now): int
    {
        $sent = 0;
        foreach ($this->subscriptionRepository->findToNotifyRenewal($now, self::RENEWAL_NOTICE_DAYS) as $subscription) {
            // A store reminds its own subscribers
            if ($this->isFromStore($subscription)) {
                continue;
            }
            if ($this->emailSender->renewalNotice($subscription, $this->offerRegistry->get($subscription->getOffer()))) {
                // Flushed one by one, an e-mail sent never sent again by a pass that fails further on
                $subscription->setRenewalNotified($subscription->getPeriodEnd());
                $this->entityManager->flush();
                ++$sent;
            }
        }

        return $sent;
    }

    public function isSubscribed(?UserInterface $user, string $offer): bool
    {
        return \in_array($offer, $this->activeOffers($user), true);
    }

    public function activeOffers(?UserInterface $user): array
    {
        if (null === $user || null === $user->getId()) {
            return [];
        }

        // Read once per request and per member, a page asking for every lab it lists
        $key = (string) $user->getId();

        return $this->activeOffers[$key] ??= array_values(array_unique(array_map(
            static fn (Subscription $subscription): string => $subscription->getOffer(),
            array_filter($this->subscriptionRepository->findByUser($user), static fn (Subscription $subscription): bool => null === $subscription->getReference() && $subscription->grantsAccess()),
        )));
    }

    public function countFor(string $offer, string $reference): int
    {
        // Read once per request, a page asking for every thing it lists
        return $this->counts[$offer . '|' . $reference] ??= \count(array_filter(
            $this->subscriptionRepository->findByReference($offer, $reference),
            static fn (Subscription $subscription): bool => $subscription->grantsAccess(),
        ));
    }

    // Whether a subscription was taken out in an app store, which charges it and alone can stop it (see StoreSubscriptionService)
    public function isFromStore(Subscription $subscription): bool
    {
        return $this->storeRegistry->has($subscription->getGateway());
    }

    // Whether anything installed sells a subscription, and a provider can charge one
    public function isAvailable(): bool
    {
        return !$this->offerRegistry->isEmpty() && null !== $this->findGateway();
    }

    // The row of a subscription met for the first time, from the metadata given at checkout. A subscription taken out on another site, or outside any, is left alone
    private function create(SubscriptionState $state): ?Subscription
    {
        if ($this->site() !== ($state->metadata['site'] ?? $this->site())) {
            return null;
        }

        $offer = $this->offerRegistry->get($state->metadata['offer'] ?? '');
        $interval = SubscriptionInterval::tryFrom($state->metadata['interval'] ?? '');
        if (null === $offer || null === $interval || null === $amount = $offer->amountFor($interval)) {
            $this->logger->warning('Subscription {id} names no offer of this site', ['id' => $state->subscriptionId]);

            return null;
        }

        $subscription = new Subscription($state->gateway, $state->subscriptionId, $state->customerId, $offer->id, $interval, $amount, $this->currency(), '1' === ($state->metadata['test'] ?? '0'))
            ->setUser($this->user($state->metadata['user'] ?? ''))
            ->setEmail($state->metadata['email'] ?? null)
            ->setLocale($state->metadata['locale'] ?? null ?: null)
            ->setWithdrawalWaived(self::moment($state->metadata['withdrawal_waived'] ?? ''))
            ->setStartsAt(self::moment($state->metadata['starts_at'] ?? ''))
            ->setReference($state->metadata['reference'] ?? null ?: null)
            ->setReferenceLabel($state->metadata['reference_label'] ?? null ?: null);

        $this->entityManager->persist($subscription);

        return $subscription;
    }

    // A subscription is taken out once per member, or once per reference with one; a repeatable offer as many times as wanted
    private function guardNotHeld(UserInterface $user, SubscriptionOffer $offer, ?string $reference): void
    {
        if (null === $reference) {
            if ($this->holds($user, $offer->id, null)) {
                throw new \InvalidArgumentException(sprintf('The member already holds the subscription "%s"', $offer->id));
            }

            return;
        }

        if (!SubscriptionReference::isValid($reference)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a subscription reference', $reference));
        }

        if (!$offer->repeatable && $this->holds($user, $offer->id, $reference)) {
            throw new \InvalidArgumentException(sprintf('The subscription "%s" is already held for "%s"', $offer->id, $reference));
        }
    }

    // The period a notification paid, recorded as an order of its own
    private function record(Subscription $subscription, SubscriptionNotification $notification): void
    {
        $charge = $notification->charge;
        if (null === $charge) {
            return;
        }

        $offer = $this->offerRegistry->get($subscription->getOffer());
        $this->basketService->recordSubscriptionCharge($subscription, $charge, new SubscriptionPeriod(
            $subscription->getOffer(),
            $offer?->name($subscription->getLocale()) ?? $subscription->getOffer(),
            $charge->amount,
            $offer->vatRate ?? 0.0,
            $charge->currency,
            self::date($charge->periodStart),
            self::date($charge->periodEnd),
        ));
    }

    // Writes a subscription just confirmed and lets the site create what it sells, both or neither
    private function confirm(SubscriptionState $state, Subscription $subscription): void
    {
        $this->entityManager->beginTransaction();

        try {
            $this->writeState($state, $subscription);
            $this->eventDispatcher->dispatch(new SubscriptionConfirmedEvent($subscription, $state->metadata));
            $this->entityManager->commit();
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();

            throw $exception;
        }
    }

    // What the member is told of a change: a start put off, which the shop is told too, a renewal that failed, a subscription that ended
    private function tell(Subscription $subscription, SubscriptionNotification $notification, bool $wasRunning): void
    {
        $offer = $this->offerRegistry->get($subscription->getOffer());
        // No order confirms it before its first charge
        if (!$wasRunning && $subscription->isWaiting()) {
            $this->shopNotifier->subscriptionTaken($subscription);
            $this->emailSender->deferred($subscription, $offer);
        }

        if ($notification->paymentFailed) {
            $this->emailSender->paymentFailed($subscription, $offer);
        }

        if ($wasRunning && SubscriptionStatus::Canceled === $subscription->getStatus()) {
            $this->emailSender->canceled($subscription, $offer);
        }
    }

    // Whether a subscription can move to another offer at all: running, started, since a change is charged at once, and not one of several units
    private function isMovable(Subscription $subscription): bool
    {
        return $subscription->getStatus()->grantsAccess() && !$subscription->isWaiting() && true !== $this->offerRegistry->get($subscription->getOffer())?->repeatable;
    }

    // What a subscription becomes, refused for one not movable, for what it is already and for an offer sold otherwise or held already for the same thing
    private function changeRequest(Subscription $subscription, string $offerId, SubscriptionInterval $interval): SubscriptionChangeRequest
    {
        $offer = $this->offerRegistry->get($offerId);
        $amount = $offer?->amountFor($interval);
        if (null === $offer || null === $amount || $offer->repeatable || !$this->isMovable($subscription)) {
            throw new \InvalidArgumentException(sprintf('The subscription cannot be moved to "%s" by the %s', $offerId, $interval->value));
        }

        if ($offer->id === $subscription->getOffer()) {
            if ($interval === $subscription->getInterval()) {
                throw new \InvalidArgumentException(sprintf('The subscription is on "%s" by the %s already', $offerId, $interval->value));
            }
        } elseif ($this->holds($subscription->getUser(), $offer->id, $subscription->getReference())) {
            throw new \InvalidArgumentException(sprintf('The subscription "%s" is already held', $offerId));
        }

        return new SubscriptionChangeRequest(
            $subscription->getCurrency(),
            $offer->name($subscription->getLocale()),
            $amount,
            $interval,
            ['offer' => $offer->id, 'interval' => $interval->value, 'amount' => (string) $amount],
            $this->chargeAfterChange($subscription, $offer),
        );
    }

    // Whether its next charge was put off by time paid otherwise, an hour being kept for the change to reach the provider before it
    private function isPaidAhead(Subscription $subscription): bool
    {
        return SubscriptionStatus::Trialing === $subscription->getStatus() && $subscription->getPeriodEnd() > new \DateTimeImmutable('+1 hour');
    }

    // The next charge of a subscription moved while time is paid ahead: the same day on the same offer, sooner on a dearer one, the days left being worth fewer of its own. Null when nothing is paid ahead
    private function chargeAfterChange(Subscription $subscription, SubscriptionOffer $offer): ?int
    {
        $end = $subscription->getPeriodEnd()?->getTimestamp();
        if (null === $end || !$this->isPaidAhead($subscription)) {
            return null;
        }

        if ($this->waitsForPaidDays($subscription, $offer)) {
            throw new \InvalidArgumentException(sprintf('The subscription can be moved to "%s" once the days paid have run out', $offer->id));
        }

        $current = $this->offerRegistry->get($subscription->getOffer());
        if (null === $current || $offer->id === $current->id) {
            return $end;
        }

        return time() + intdiv(($end - time()) * $current->yearlyValue(), max(1, $offer->yearlyValue()));
    }

    // The day a charge is put off to, null for a subscription the provider no longer runs or a day too far away
    private function postponedTo(SubscriptionState $state, int $days): ?int
    {
        $running = \in_array(SubscriptionStatus::fromGateway($state->status), [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true);
        if (!$running || null === $state->periodEnd) {
            return null;
        }

        $chargeAt = max($state->periodEnd + $days * 86400, time() + 86400);

        return $chargeAt <= time() + self::LONGEST_POSTPONEMENT_DAYS * 86400 ? $chargeAt : null;
    }

    // The day a start is brought forward to, null when it would not be earlier or when the provider holds no paid time, a start put off by the right of withdrawal alone not being a trial
    private function broughtForwardTo(SubscriptionState $state, Subscription $subscription, \DateTimeImmutable $startsAt): ?int
    {
        if (SubscriptionStatus::Trialing !== SubscriptionStatus::fromGateway($state->status) || null === $state->periodEnd) {
            return null;
        }

        $withdrawalEnd = null === $subscription->getWithdrawalWaived() ? WithdrawalPeriod::endOf($subscription->getCreation())->getTimestamp() : 0;
        $chargeAt = max($startsAt->getTimestamp(), time() + 86400, $withdrawalEnd);

        return $chargeAt < $state->periodEnd ? $chargeAt : null;
    }

    // The references kept in the metadata, the oldest leaving first once it is full
    /** @param list<string> $references */
    private static function latest(array $references): string
    {
        while (\strlen(implode(',', $references)) > self::METADATA_LENGTH) {
            array_shift($references);
        }

        return implode(',', $references);
    }

    // Whether a subscription to that offer stands already, for the reference or else for the member, one waiting for its start included
    private function holds(?UserInterface $user, string $offer, ?string $reference): bool
    {
        $subscriptions = match (true) {
            null !== $reference => $this->subscriptionRepository->findByReference($offer, $reference),
            null === $user?->getId() => [],
            default => $this->subscriptionRepository->findByUser($user),
        };

        return array_any($subscriptions, static fn (Subscription $subscription): bool => $offer === $subscription->getOffer() && $reference === $subscription->getReference() && $subscription->isHeld());
    }

    // The lock every write of a subscription's row waits for
    private function lock(string $gateway, string $subscriptionId): SharedLockInterface
    {
        $lock = $this->lockFactory->createLock('payment-subscription-' . $gateway . '-' . $subscriptionId);
        $lock->acquire(true);

        return $lock;
    }

    // The offer and period a change wrote at the provider, followed by whichever of its answer and its notifications comes first
    private function followPlan(SubscriptionState $state, Subscription $subscription): void
    {
        $interval = SubscriptionInterval::tryFrom($state->metadata['interval'] ?? '');
        $offer = $state->metadata['offer'] ?? '';
        $amount = $state->metadata['amount'] ?? '';
        if (null !== $interval && '' !== $offer && ctype_digit($amount)) {
            $subscription->changePlan($offer, $interval, (int) $amount);
        }
    }

    // The state the provider answered, written over the row
    private function writeState(SubscriptionState $state, Subscription $subscription): void
    {
        $this->followPlan($state, $subscription);
        $subscription->sync(
            SubscriptionStatus::fromGateway($state->status),
            self::date($state->periodEnd) ?? $subscription->getPeriodEnd(),
            $state->cancelAtPeriodEnd,
        );
        $this->entityManager->flush();
    }

    // A provider's timestamp in the site's own timezone, so it reads back from the database as it was written
    private static function date(?int $timestamp): ?\DateTimeImmutable
    {
        return null !== $timestamp ? new \DateTimeImmutable('@' . $timestamp)->setTimezone(new \DateTimeZone(date_default_timezone_get())) : null;
    }

    // A timestamp carried by the metadata, null when it was left empty
    private static function moment(string $timestamp): ?\DateTimeImmutable
    {
        return ctype_digit($timestamp) ? self::date((int) $timestamp) : null;
    }

    // The member the checkout was opened for, through the interface Doctrine maps onto the site's own User
    private function user(string $id): ?UserInterface
    {
        $user = '' !== $id ? $this->entityManager->find(UserInterface::class, $id) : null;

        return $user instanceof UserInterface ? $user : null;
    }

    // The provider the subscription was taken out with
    private function gatewayOf(Subscription $subscription): SubscriptionGatewayInterface
    {
        $gateway = $this->gatewayRegistry->has($subscription->getGateway()) ? $this->gatewayRegistry->get($subscription->getGateway()) : null;
        if (!$gateway instanceof SubscriptionGatewayInterface) {
            throw new PaymentUnavailableException(sprintf('The provider "%s" charges no subscription', $subscription->getGateway()));
        }

        return $gateway;
    }

    // The provider the subscription was taken out with, able to move it to another offer
    private function changeableGatewayOf(Subscription $subscription): ChangeableSubscriptionGatewayInterface
    {
        $gateway = $this->gatewayOf($subscription);
        if (!$gateway instanceof ChangeableSubscriptionGatewayInterface) {
            throw new PaymentUnavailableException(sprintf('The provider "%s" moves no subscription to another offer', $subscription->getGateway()));
        }

        return $gateway;
    }

    // The provider the subscription was taken out with, null when it puts no charge off
    private function postponableGatewayOf(Subscription $subscription): ?PostponableSubscriptionGatewayInterface
    {
        $gateway = $this->gatewayRegistry->has($subscription->getGateway()) ? $this->gatewayRegistry->get($subscription->getGateway()) : null;

        return $gateway instanceof PostponableSubscriptionGatewayInterface ? $gateway : null;
    }

    // The provider new subscriptions are taken out with: the first of those offered able to charge on a cadence
    private function gateway(): SubscriptionGatewayInterface
    {
        return $this->findGateway() ?? throw new PaymentUnavailableException('No payment gateway able to charge a subscription holds a key');
    }

    private function findGateway(): ?SubscriptionGatewayInterface
    {
        foreach ($this->gatewayRegistry->getOffered() as $gateway) {
            if ($gateway instanceof SubscriptionGatewayInterface) {
                return $gateway;
            }
        }

        return null;
    }

    // What tells this site's subscriptions from another's on a shared Stripe account
    private function site(): string
    {
        return (string) $this->configService->get('site-url');
    }

    // The currency the shop charges in, the one a subscription is priced in too
    private function currency(): string
    {
        return strtoupper((string) $this->configService->get('shop-currency')) ?: 'EUR';
    }
}
