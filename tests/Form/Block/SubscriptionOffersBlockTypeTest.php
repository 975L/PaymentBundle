<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Form\Block;

use c975L\PaymentBundle\Form\Block\SubscriptionOffersBlockType;
use c975L\UiBundle\Service\BlockAnchorSlugger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormTypeInterface;

// The offers kind, checked on what a block editor depends on: nothing required, and its own words looked up in this bundle's domain
class SubscriptionOffersBlockTypeTest extends TestCase
{
    public function testNothingIsRequiredAndTheButtonSpeaksThePaymentDomain(): void
    {
        $added = [];
        $builder = $this->createStub(FormBuilderInterface::class);
        $builder->method('add')->willReturnCallback(static function (string | FormBuilderInterface $name, ?string $type = null, array $options = []) use (&$added, $builder): FormBuilderInterface {
            if (\is_string($name)) {
                $added[$name] = $options;
            }

            return $builder;
        });

        $type = new SubscriptionOffersBlockType($this->createStub(BlockAnchorSlugger::class));
        $this->assertInstanceOf(FormTypeInterface::class, $type);
        $type->buildForm($builder, []);

        foreach (['title', 'text', 'ctaLabel', 'ctaUrl'] as $field) {
            $this->assertFalse($added[$field]['required'], $field);
        }
        $this->assertSame('payment', $added['ctaLabel']['translation_domain']);
        $this->assertArrayNotHasKey('translation_domain', $added['title']);
    }
}
