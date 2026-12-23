<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Solu1\XCommerceSulu\Controller\Admin\SecurityContext;

final class XCommerceAdmin extends Admin
{
    public const VIEW = 'x_commerce_sulu.settings';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly ?SecurityCheckerInterface $securityChecker = null,
    ) {
    }

    /**
     * @return array<string, array<string, array<string, list<string>>>>
     */
    public function getSecurityContexts(): array
    {
        return [
            self::SULU_ADMIN_SECURITY_SYSTEM => [
                'Settings' => [
                    SecurityContext::CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::ADD,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                    ],
                ],
            ],
        ];
    }

    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (!$navigationItemCollection->has(Admin::SETTINGS_NAVIGATION_ITEM)) {
            return;
        }
        $allowed = null === $this->securityChecker
            || $this->securityChecker->hasPermission(SecurityContext::CONTEXT, PermissionTypes::VIEW);
        if (!$allowed) {
            return;
        }

        $item = new NavigationItem('x_commerce_sulu.x_commerce');
        $item->setPosition(100);
        $item->setView(self::VIEW);

        $navigationItemCollection->get(Admin::SETTINGS_NAVIGATION_ITEM)->addChild($item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        $viewCollection->add(
            $this->viewBuilderFactory->createViewBuilder(self::VIEW, '/x-commerce', 'x_commerce_settings'),
        );
    }
}
