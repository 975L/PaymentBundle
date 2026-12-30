<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Service\LocalizedUrlGenerator;
use c975L\UiBundle\Contract\InternalLinkLocalizerInterface;

// Localises this bundle's three visitor links, like SiteBundle's PageLinkLocalizer, to keep the page language
class PaymentLinkLocalizer implements InternalLinkLocalizerInterface
{
    // The three screens served bare and localised, listed exactly, keeping query or anchor but no extra segment
    private const array PATHS = [
        '#^/shop/basket/display(?<rest>[?\#].*)?$#' => 'basket_display',
        '#^/shop/basket/validate(?<rest>[?\#].*)?$#' => 'basket_validate',
        '#^/account/orders(?<rest>[?\#].*)?$#' => 'customer_orders',
    ];

    public function __construct(private readonly LocalizedUrlGenerator $localizedUrlGenerator)
    {
    }

    public function localize(string $value): string
    {
        // A whole rich text: only what an href holds is a link, the same words elsewhere in the prose being prose
        if (str_contains($value, 'href="')) {
            return (string) preg_replace_callback(
                '#href="([^"]*)"#',
                fn (array $matches): string => sprintf('href="%s"', $this->localizePath($matches[1])),
                $value
            );
        }

        return $this->localizePath($value);
    }

    // The generator holds the whole rule - the language being read, the twin, the fallback - so a stored link, a menu item and a template's own "localized_path" all read a link the same way
    private function localizePath(string $path): string
    {
        foreach (self::PATHS as $pattern => $route) {
            if (1 === preg_match($pattern, $path, $matches)) {
                return $this->localizedUrlGenerator->path($route) . ($matches['rest'] ?? '');
            }
        }

        return $path;
    }
}
