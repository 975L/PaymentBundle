<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Email;

use Symfony\Contracts\Translation\LocaleAwareInterface;

// Writes an e-mail in the recipient's language then restores $translator, so a later one is not in the wrong language
trait SwitchesTranslatorLocaleTrait
{
    // Switches the translator over and hands back what it was on
    private function useLocale(?string $locale): ?string
    {
        if (null === $locale || '' === $locale || !$this->translator instanceof LocaleAwareInterface) {
            return null;
        }

        $previous = $this->translator->getLocale();
        $this->translator->setLocale($locale);

        return $previous;
    }
}
