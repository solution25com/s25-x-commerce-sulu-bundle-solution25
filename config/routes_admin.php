<?php

declare(strict_types=1);

use Solu1\XCommerceSulu\Controller\Admin\ConnectionController;
use Solu1\XCommerceSulu\Controller\Admin\DisconnectController;
use Solu1\XCommerceSulu\Controller\Admin\OverviewController;
use Solu1\XCommerceSulu\Controller\Admin\SettingsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('x_commerce_sulu.admin_overview', '/x-commerce/overview')
        ->controller(OverviewController::class)
        ->methods(['GET']);
    $routes->add('x_commerce_sulu.admin_connection', '/x-commerce/connection')
        ->controller(ConnectionController::class)
        ->methods(['POST']);
    $routes->add('x_commerce_sulu.admin_disconnect', '/x-commerce/connection')
        ->controller(DisconnectController::class)
        ->methods(['DELETE']);
    $routes->add('x_commerce_sulu.admin_settings', '/x-commerce/settings')
        ->controller(SettingsController::class)
        ->methods(['PUT']);
};
