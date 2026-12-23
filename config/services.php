<?php

declare(strict_types=1);

use CmsIg\Seal\EngineInterface;
use Solu1\XCommerceSulu\Admin\XCommerceAdmin;
use Solu1\XCommerceSulu\Api\ApiAuthenticator;
use Solu1\XCommerceSulu\Api\ToolApiController;
use Solu1\XCommerceSulu\Command\HeartbeatCommand;
use Solu1\XCommerceSulu\Command\RenameMigrationCommand;
use Solu1\XCommerceSulu\Command\ToolCommand;
use Solu1\XCommerceSulu\Connection\SignedRequests;
use Solu1\XCommerceSulu\Connection\SiteChecks;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Controller\ToolsController;
use Solu1\XCommerceSulu\Shop\ProductCatalog;
use Solu1\XCommerceSulu\Shop\ProductPageRepository;
use Solu1\XCommerceSulu\Shop\ProductSourceInterface;
use Solu1\XCommerceSulu\Shop\ShopInfo;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Lead\LeadMailer;
use Solu1\XCommerceSulu\Lead\LeadService;
use Solu1\XCommerceSulu\Lead\LeadSubmittedEvent;
use Solu1\XCommerceSulu\Tool\ArgumentValidator;
use Solu1\XCommerceSulu\Tool\ToolContextFactory;
use Solu1\XCommerceSulu\Tool\ToolInterface;
use Solu1\XCommerceSulu\Tool\ToolRegistry;
use Solu1\XCommerceSulu\Tool\Tools\ContactFormSubmitTool;
use Solu1\XCommerceSulu\Tool\Tools\ContentSearchTool;
use Solu1\XCommerceSulu\Tool\Tools\PageReadTool;
use Solu1\XCommerceSulu\Tool\Tools\SiteInfoTool;
use Solu1\XCommerceSulu\Controller\Admin\ConnectionController;
use Solu1\XCommerceSulu\Controller\Admin\DisconnectController;
use Solu1\XCommerceSulu\Controller\Admin\OverviewController;
use Solu1\XCommerceSulu\Controller\Admin\SettingsController;
use Solu1\XCommerceSulu\Connection\Capabilities;
use Solu1\XCommerceSulu\Settings\SecretBox;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\EventListener\AutoHeartbeatListener;
use Solu1\XCommerceSulu\EventListener\InjectWidgetListener;
use Solu1\XCommerceSulu\Twig\XCommerceExtension;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(SecretBox::class)
        ->args(['%x_commerce_sulu.encryption_key%', '%kernel.secret%']);
    $services->set(SettingsStore::class)
        ->args([
            service('doctrine.dbal.default_connection')->nullOnInvalid(),
            service(SecretBox::class),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('monolog.logger', ['channel' => 'x_commerce']);

    $services->set(ShopKeys::class)->args([param('x_commerce_sulu.config'), service(SettingsStore::class)]);

    $services->set(WidgetRenderer::class)
        ->args([
            param('x_commerce_sulu.config'),
            service(ShopKeys::class),
            param('sulu.context'),
            \dirname(__DIR__) . '/public/widget.js',
            service(SettingsStore::class),
            service('router')->nullOnInvalid(),
            service(LeadService::class),
            service(ContentIndex::class),
            service('sulu_security.access_control_manager')->nullOnInvalid(),
        ]);

    $services->set(XCommerceExtension::class)
        ->args([service(WidgetRenderer::class), service('request_stack')])
        ->tag('twig.extension');

    $services->set(InjectWidgetListener::class)
        ->args([service(WidgetRenderer::class)])
        ->tag('kernel.event_listener', ['event' => KernelEvents::RESPONSE, 'priority' => -16]);

    $services->set(ContentIndex::class)
        ->args([
            service(EngineInterface::class)->nullOnInvalid(),
            service('twig')->nullOnInvalid(),
            service('sulu_core.webspace.webspace_manager'),
            param('kernel.environment'),
            param('x_commerce_sulu.config'),
            service(SettingsStore::class),
        ]);

    $services->set(LeadMailer::class)
        ->args([param('x_commerce_sulu.config'), service('mailer.mailer')->nullOnInvalid()])
        ->tag('kernel.event_listener', ['event' => LeadSubmittedEvent::class]);

    $services->set(LeadService::class)
        ->args([service('event_dispatcher'), service(LeadMailer::class), service('cache.app')->nullOnInvalid()]);

    $services->set(ToolContextFactory::class)
        ->args([
            service('sulu_core.webspace.webspace_manager'),
            param('x_commerce_sulu.config'),
            service(SettingsStore::class),
        ]);

    $services->set(ArgumentValidator::class);


    $services->set(SiteInfoTool::class)
        ->args([
            service('sulu_core.webspace.webspace_manager'),
            service(ContentIndex::class),
            service(LeadService::class),
            param('x_commerce_sulu.config'),
            param('kernel.environment'),
        ])
        ->tag(ToolInterface::TAG);
    $services->set(ContentSearchTool::class)->args([service(ContentIndex::class)])->tag(ToolInterface::TAG);
    $services->set(PageReadTool::class)->args([service(ContentIndex::class)])->tag(ToolInterface::TAG);
    $services->set(ContactFormSubmitTool::class)->args([service(LeadService::class)])->tag(ToolInterface::TAG);

    $services->set(ToolRegistry::class)
        ->args([
            tagged_iterator(ToolInterface::TAG),
            service(ArgumentValidator::class),
            '%x_commerce_sulu.config.disabled_tools%',
        ]);

    $services->set(ProductPageRepository::class)
        ->args([service('doctrine.orm.entity_manager')->nullOnInvalid(), service('logger')->nullOnInvalid()])
        ->tag('monolog.logger', ['channel' => 'x_commerce']);
    $services->set(ProductCatalog::class)
        ->args([
            service(ContentIndex::class),
            service(ProductPageRepository::class),
            param('x_commerce_sulu.config'),
            service('sulu_media.media_manager')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            tagged_iterator(ProductSourceInterface::TAG),
        ])
        ->tag('monolog.logger', ['channel' => 'x_commerce']);
    $services->set(ShopInfo::class)
        ->args([
            service(ContentIndex::class),
            service(ProductCatalog::class),
            service(ProductPageRepository::class),
            param('x_commerce_sulu.config'),
        ]);
    $services->set(SignedRequests::class)
        ->args([
            service(SettingsStore::class),
            service('doctrine.dbal.default_connection')->nullOnInvalid(),
        ]);
    $services->set(ToolsController::class)
        ->args([
            service(WidgetRenderer::class),
            service(ToolContextFactory::class),
            service(ToolRegistry::class),
            service(ProductCatalog::class),
            service(ShopInfo::class),
            service('logger')->nullOnInvalid(),
            service(SignedRequests::class),
            service(Capabilities::class),
        ])
        ->tag('controller.service_arguments')
        ->tag('monolog.logger', ['channel' => 'x_commerce'])
        ->public();

    $services->set(ApiAuthenticator::class)->args([param('x_commerce_sulu.config')]);

    $services->set(ToolApiController::class)
        ->args([
            service(ApiAuthenticator::class),
            service(ToolRegistry::class),
            service(ToolContextFactory::class),
            service(ContentIndex::class),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('controller.service_arguments')
        ->tag('monolog.logger', ['channel' => 'x_commerce'])
        ->public();

    $services->set(ToolCommand::class)
        ->args([service(ToolRegistry::class), service(ToolContextFactory::class)])
        ->tag('console.command');


    $services->set(XCommerceAdmin::class)
        ->args([
            service('sulu_admin.view_builder_factory'),
            service('sulu_security.security_checker')->nullOnInvalid(),
        ])
        ->tag('sulu.admin')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set(OverviewController::class)
        ->args([
            service('sulu_core.webspace.webspace_manager'),
            param('x_commerce_sulu.config'),
            service(ShopKeys::class),
            service(XCommerceClient::class),
            service(ToolRegistry::class),
            service(SettingsStore::class),
            service(EngineInterface::class)->nullOnInvalid(),
            service('sulu_admin.form_metadata_provider')->nullOnInvalid(),
            service('sulu_form.repository.form')->nullOnInvalid(),
            service(WidgetRenderer::class),
        ])
        ->tag('controller.service_arguments')
        ->public();

    $services->set(XCommerceClient::class)
        ->args([
            service(ShopKeys::class),
            service('sulu_core.webspace.webspace_manager'),
            param('kernel.environment'),
            service('http_client')->nullOnInvalid(),
            service('router')->nullOnInvalid(),
        ]);
    $services->set(SiteChecks::class)
        ->args([
            service('sulu_core.webspace.webspace_manager'),
            service(ContentIndex::class),
            service(ProductPageRepository::class),
            service(ProductCatalog::class),
            service(WidgetRenderer::class),
            service(ShopKeys::class),
            param('kernel.environment'),
            service('http_client')->nullOnInvalid(),
            service('router')->nullOnInvalid(),
        ]);
    $services->set(Capabilities::class)
        ->args([
            service(ShopKeys::class),
            service(XCommerceClient::class),
            service('cache.app')->nullOnInvalid(),
            inline_service(HttpClientInterface::class)
                ->factory([XCommerceClient::class, 'guarded'])
                ->args([service('http_client')->nullOnInvalid(), param('kernel.environment')]),
        ]);
    $services->set(ConnectionController::class)
        ->args([
            service(XCommerceClient::class),
            service('sulu_core.webspace.webspace_manager'),
            service(SiteChecks::class),
            service(SettingsStore::class),
        ])
        ->tag('controller.service_arguments')
        ->public();
    $services->set(SettingsController::class)
        ->args([
            service(SettingsStore::class),
            service(XCommerceClient::class),
            service('sulu_core.webspace.webspace_manager'),
            service('security.token_storage')->nullOnInvalid(),
            service('sulu_http_cache.cache_manager')->nullOnInvalid(),
            service(Capabilities::class),
        ])
        ->tag('controller.service_arguments')
        ->public();
    $services->set(DisconnectController::class)
        ->args([
            service(SettingsStore::class),
            service('sulu_core.webspace.webspace_manager'),
            service('security.token_storage')->nullOnInvalid(),
            service('sulu_http_cache.cache_manager')->nullOnInvalid(),
            service(Capabilities::class),
        ])
        ->tag('controller.service_arguments')
        ->public();
    $services->set(AutoHeartbeatListener::class)
        ->args([
            service(WidgetRenderer::class),
            service(ShopKeys::class),
            service(XCommerceClient::class),
            service('cache.app')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            service(SettingsStore::class),
        ])
        ->tag('kernel.event_listener', ['event' => KernelEvents::TERMINATE])
        ->tag('monolog.logger', ['channel' => 'x_commerce']);
    $services->set(HeartbeatCommand::class)
        ->args([service(XCommerceClient::class), service(ToolContextFactory::class), service(SettingsStore::class)])
        ->tag('console.command');
    $services->set(RenameMigrationCommand::class)
        ->args([service('doctrine.dbal.default_connection')->nullOnInvalid()])
        ->tag('console.command');
};
