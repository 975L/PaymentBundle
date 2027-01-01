<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// A product sold in the app for the stores: $consumable fixed at Apple, $price in French euro cents, names by locale, $screenshot
final readonly class InAppProduct
{
    // The code each site locale is published under, Apple and Google naming several languages differently and Apple lacking some
    /** @var array<string, array{apple: ?string, google: string}> */
    public const array STORE_LOCALES = [
        'fr' => ['apple' => 'fr-FR', 'google' => 'fr-FR'],
        'en' => ['apple' => 'en-US', 'google' => 'en-US'],
        'es' => ['apple' => 'es-ES', 'google' => 'es-ES'],
        'it' => ['apple' => 'it', 'google' => 'it-IT'],
        'de' => ['apple' => 'de-DE', 'google' => 'de-DE'],
        'pt' => ['apple' => 'pt-PT', 'google' => 'pt-PT'],
        'nl' => ['apple' => 'nl-NL', 'google' => 'nl-NL'],
        'sv' => ['apple' => 'sv', 'google' => 'sv-SE'],
        'no' => ['apple' => 'no', 'google' => 'no-NO'],
        'fi' => ['apple' => 'fi', 'google' => 'fi-FI'],
        'da' => ['apple' => 'da', 'google' => 'da-DK'],
        'pl' => ['apple' => 'pl', 'google' => 'pl-PL'],
        'el' => ['apple' => 'el', 'google' => 'el-GR'],
        'ro' => ['apple' => 'ro', 'google' => 'ro'],
        'cs' => ['apple' => 'cs', 'google' => 'cs-CZ'],
        'sk' => ['apple' => 'sk', 'google' => 'sk'],
        'hu' => ['apple' => 'hu', 'google' => 'hu-HU'],
        'bg' => ['apple' => null, 'google' => 'bg'],
        'hr' => ['apple' => 'hr', 'google' => 'hr'],
        'sl' => ['apple' => 'sl-SI', 'google' => 'sl'],
        'et' => ['apple' => null, 'google' => 'et'],
        'lv' => ['apple' => null, 'google' => 'lv'],
        'lt' => ['apple' => null, 'google' => 'lt'],
        'is' => ['apple' => null, 'google' => 'is-IS'],
    ];

    /**
     * @param array<string, string> $names
     * @param array<string, string> $descriptions
     */
    public function __construct(
        public string $productId,
        public int $price,
        public array $names,
        public array $descriptions = [],
        public ?string $screenshot = null,
        public bool $consumable = false,
    ) {
        // Both stores refuse anything else, Google a hyphen included, and Apple never lets an id once used be taken again
        if (1 !== preg_match('/^[a-z0-9][a-z0-9._]{0,99}$/', $productId)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a product id both stores accept', $productId));
        }
    }

    // A site's slug turned into an id both stores accept, so a product id is derived and never typed: "chateau-hurlton-orage" under "back" gives "back.chateau_hurlton_orage"
    public static function idFor(string $prefix, string $slug): string
    {
        return $prefix . '.' . str_replace('-', '_', $slug);
    }
}
