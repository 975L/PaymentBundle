<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Command;

use c975L\PaymentBundle\Service\SubscriptionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'c975l:payment:subscriptions:renewal-notice',
    description: 'Reminds the yearly members their subscription renews within six weeks and how to stop it, once per period',
)]
class SubscriptionRenewalNoticeCommand extends Command
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
    ) {
        parent::__construct();
    }

    // Safe to run again: a period already told is not told twice
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->subscriptionService->notifyRenewals(new \DateTimeImmutable());

        new SymfonyStyle($input, $output)->success(sprintf('%d renewal notice(s) sent.', $count));

        return Command::SUCCESS;
    }
}
