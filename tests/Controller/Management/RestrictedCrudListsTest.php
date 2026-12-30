<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Controller\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Controller\Management\DiscountCrudController;
use c975L\PaymentBundle\Controller\Management\GiftCardCrudController;
use c975L\PaymentBundle\Controller\Management\ShippingZoneCrudController;
use c975L\PaymentBundle\Service\GiftCardService;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The lists whose search would tell an editor whether a code exists, their rows being hidden alone
class RestrictedCrudListsTest extends TestCase
{
    // Every action of the three screens asks the administrators' role, the list first
    public function testTheListsAreTheAdministratorsAlone(): void
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnArgument(0);
        $translator = $this->createStub(TranslatorInterface::class);

        $this->assertRestricted(new DiscountCrudController($configService, $this->createStub(PaymentTestModeInterface::class), $translator), [Action::NEW, Action::EDIT, Action::DELETE]);
        $this->assertRestricted(new ShippingZoneCrudController($configService, $translator), [Action::NEW, Action::EDIT, Action::DELETE]);
        $this->assertRestricted(new GiftCardCrudController(
            $configService,
            $this->createStub(GiftCardService::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(AdminUrlGeneratorInterface::class),
            $this->createStub(UrlGeneratorInterface::class),
            $translator,
        ), [Action::DETAIL, Action::EDIT, Action::DELETE, 'issue']);
    }

    /**
     * @param AbstractCrudController<object> $controller
     * @param list<string>                   $actions
     */
    private function assertRestricted(AbstractCrudController $controller, array $actions): void
    {
        $defaults = Actions::new()->add(Crud::PAGE_INDEX, Action::EDIT)->add(Crud::PAGE_INDEX, Action::DELETE);
        $permissions = $controller->configureActions($defaults)->getAsDto(null)->getActionPermissions();

        foreach ([Action::INDEX, ...$actions] as $action) {
            $this->assertSame('site-role-admin', $permissions[$action] ?? null, $controller::class . ' ' . $action);
        }
    }
}
