<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Form\Block;

use c975L\UiBundle\Form\Block\AbstractBlockType;
use c975L\UiBundle\Form\Block\HasAnchorFieldTrait;
use c975L\UiBundle\Form\Block\HasBackgroundFieldTrait;
use c975L\UiBundle\Form\Block\HasCssClassesFieldTrait;
use c975L\UiBundle\Form\LinkTargetType;
use c975L\UiBundle\Form\TrixEditorType;
use c975L\UiBundle\Service\BlockAnchorSlugger;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

// The words around the offers, the prices being read from what the site sells
class SubscriptionOffersBlockType extends AbstractBlockType
{
    use HasAnchorFieldTrait;

    use HasBackgroundFieldTrait;

    use HasCssClassesFieldTrait;

    public function __construct(private readonly BlockAnchorSlugger $anchorSlugger)
    {
    }

    // Labelled in UiBundle's domain, whose words every field but the button's label shares with its own kinds
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->addAnchorField($builder, $this->anchorSlugger);

        $builder
            ->add('title', TextType::class, [
                'label' => 'label.title',
                'required' => false,
            ])
            ->add('text', TrixEditorType::class, [
                'label' => 'label.text',
                'required' => false,
            ])
            // Shown to a visitor alone, a member signed in having the forms of the cards
            ->add('ctaLabel', TextType::class, [
                'label' => 'label.block_subscription_offers_cta_label',
                'help' => 'label.block_subscription_offers_cta_help',
                'translation_domain' => 'payment',
                'required' => false,
            ])
            ->add('ctaUrl', LinkTargetType::class, [
                'label' => 'label.url',
                'required' => false,
            ]);

        $this->addBackgroundField($builder);
        $this->addCssClassesField($builder);
    }
}
