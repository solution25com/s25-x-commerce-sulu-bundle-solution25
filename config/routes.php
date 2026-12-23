<?php

declare(strict_types=1);

use Solu1\XCommerceSulu\Api\ToolApiController;
use Solu1\XCommerceSulu\Controller\ToolsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('x_commerce_sulu_api_status', '/x-commerce/api/v1/status')
        ->controller([ToolApiController::class, 'status'])
        ->methods(['GET']);

    $routes->add('x_commerce_sulu_api_tools', '/x-commerce/api/v1/tools')
        ->controller([ToolApiController::class, 'list'])
        ->methods(['GET']);

    $routes->add('x_commerce_sulu_api_tool_call', '/x-commerce/api/v1/tools/{name}')
        ->controller([ToolApiController::class, 'call'])
        ->requirements(['name' => '[a-z][a-z0-9_]{0,63}'])
        ->methods(['POST']);

    $routes->add('x_commerce_sulu_tools_products', '/x-commerce/tools/products')
        ->controller([ToolsController::class, 'products'])
        ->methods(['GET']);

    $routes->add('x_commerce_sulu_tools_shop_info', '/x-commerce/tools/shop-info')
        ->controller([ToolsController::class, 'shopInfo'])
        ->methods(['GET']);

    $routes->add('x_commerce_sulu_tools_contact', '/x-commerce/tools/contact')
        ->controller([ToolsController::class, 'contact'])
        ->methods(['POST']);
};
