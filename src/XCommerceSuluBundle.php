<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class XCommerceSuluBundle extends AbstractBundle
{
    protected string $extensionAlias = 'x_commerce_sulu';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->defaultTrue()->info('Master switch for the storefront widget.')->end()
                ->booleanNode('auto_inject')
                    ->defaultTrue()
                    ->info('Add the widget before </body> when the page did not place it with x_commerce_widget().')
                ->end()
                ->scalarNode('widget_url')
                    ->defaultNull()
                    ->info(
                        'Embed loader URL, e.g. https://cdn.x-commerce.io/widget.js. '
                        . 'Null serves the copy shipped with this bundle.'
                    )
                ->end()
                ->scalarNode('shop_key')
                    ->defaultNull()
                    ->info('Shop key copied from X-Commerce. Public: it is bound to the shop\'s allowed domains.')
                ->end()
                ->scalarNode('api_url')
                    ->defaultValue('https://x-commerce.io/api/chat/v1')
                    ->info(
                        'X-Commerce chat API base URL (the routes are /api/chat/v1/...). '
                        . 'The final host is still open.'
                    )
                ->end()
                ->scalarNode('server_api_url')
                    ->defaultNull()
                    ->info(
                        'Chat API address for server-side calls (heartbeat) when it differs from api_url, '
                        . 'e.g. inside Docker. Null uses api_url.'
                    )
                ->end()
                ->scalarNode('assistant_name')
                    ->defaultValue('Mia')
                    ->info('Shown until the X-Commerce widget config has loaded.')
                ->end()
                ->arrayNode('search')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultTrue()
                            ->info('Offer "Ask the assistant" in the site search field.')
                        ->end()
                        ->scalarNode('selector')
                            ->defaultNull()
                            ->info('CSS selector of the search input. Null finds it automatically.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('consent')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('cmp_vendor')
                            ->defaultNull()
                            ->info('consentmanager.net vendor id. When set, the loader only runs after consent.')
                        ->end()
                        ->booleanNode('required')
                            ->defaultFalse()
                            ->info(
                                'Load the assistant only after cookie consent: the widget waits until the cookie '
                                . 'below is set (or a consent tool dispatches the x-commerce:consent event). '
                                . 'Saved admin settings win.'
                            )
                        ->end()
                        ->scalarNode('cookie')
                            ->defaultValue('x-commerce-chat')
                            ->info('Name of the consent cookie the widget waits for when consent is required.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('products')
                    ->info(
                        'Product pages for the findProducts tool (GET /x-commerce/tools/products). '
                        . 'Sites without such pages answer with an empty list.'
                    )
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('templates')
                            ->scalarPrototype()->end()
                            ->defaultValue(['product'])
                            ->info('Page template keys that are products.')
                        ->end()
                        ->scalarNode('currency')
                            ->defaultValue('EUR')
                            ->info('ISO currency of the price property.')
                        ->end()
                        ->arrayNode('properties')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('price')
                                    ->defaultValue('price')
                                    ->info('Text property with the price, e.g. "14.90".')
                                ->end()
                                ->scalarNode('sku')->defaultValue('sku')->info('Article number.')->end()
                                ->scalarNode('stock')
                                    ->defaultValue('stock')
                                    ->info('Availability text, e.g. "In stock" or "Out of stock".')
                                ->end()
                                ->arrayNode('description')
                                    ->scalarPrototype()->end()
                                    ->defaultValue(['teaser', 'description'])
                                    ->info('First non-empty one is used.')
                                ->end()
                                ->scalarNode('image')
                                    ->defaultValue('image')
                                    ->info('Single media property; the search index image is used when empty.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('shop_info')
                    ->info(
                        'Extra pages whose text the answerQuestions tool gets (GET /x-commerce/tools/shop-info), '
                        . 'e.g. shipping and returns.'
                    )
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('pages')
                            ->scalarPrototype()->end()
                            ->info(
                                'Paths, e.g. ["/shipping", "/faq"]. Empty: found by their address or title '
                                . '(shipping, delivery, payment, returns, FAQ, about, contact, imprint, terms).'
                            )
                        ->end()
                        ->booleanNode('auto_pages')
                            ->defaultTrue()
                            ->info('Find those pages automatically when "pages" is empty.')
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('encryption_key')
                    ->defaultNull()
                    ->info(
                        'Encrypts the shop key saved in the admin: 32 bytes as base64 or hex '
                        . '("openssl rand -base64 32"). Use an env var. Null derives one from APP_SECRET.'
                    )
                ->end()
                ->arrayNode('api')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('token')
                            ->defaultNull()
                            ->info(
                                'Bearer token for the tool API (/x-commerce/api/v1). '
                                . 'Null switches the API off. Use an env var.'
                            )
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('tools')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('disabled')
                            ->scalarPrototype()->end()
                            ->info('Tool names to switch off, e.g. [contact_form_submit].')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('exclude_paths')
                    ->info('Path prefixes the assistant must not search or read, e.g. ["/preview", "/intern"].')
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('facts')
                    ->info('Public facts the assistant may use, e.g. contact_email, phone, opening_hours.')
                    ->useAttributeAsKey('name')
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('leads')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('recipient')
                            ->defaultNull()
                            ->info(
                                'E-mail address that receives contact requests. '
                                . 'Null: only your own LeadSubmittedEvent listeners.'
                            )
                        ->end()
                        ->scalarNode('sender')
                            ->defaultNull()
                            ->info('From address. Null uses the mailer default.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('webspaces')
                    ->info('Per-webspace overrides, keyed by webspace key.')
                    ->useAttributeAsKey('key')
                    ->arrayPrototype()
                        ->children()
                            ->booleanNode('enabled')->end()
                            ->booleanNode('auto_inject')->end()
                            ->scalarNode('assistant_name')->end()
                            ->scalarNode('shop_key')->end()
                            ->arrayNode('search')
                                ->children()
                                    ->booleanNode('enabled')->end()
                                    ->scalarNode('selector')->end()
                                ->end()
                            ->end()
                            ->arrayNode('exclude_paths')
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('facts')
                                ->useAttributeAsKey('name')
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('leads')
                                ->children()
                                    ->scalarNode('recipient')->end()
                                ->end()
                            ->end()
                            ->arrayNode('consent')
                                ->info('Consent for this webspace; an option left out inherits the global setting.')
                                ->children()
                                    ->booleanNode('required')
                                        ->info('Load the assistant only after cookie consent on this webspace.')
                                    ->end()
                                    ->scalarNode('cookie')
                                        ->info('Consent cookie the widget waits for on this webspace.')
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', [
                'migrations_paths' => ['Solu1\\XCommerceSulu\\Migrations' => \dirname(__DIR__) . '/migrations'],
            ]);
        }

        if (!$builder->hasExtension('doctrine')) {
            return;
        }

        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'XCommerceSulu' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Settings/Entity',
                        'prefix' => 'Solu1\\XCommerceSulu\\Settings\\Entity',
                        'alias' => 'XCommerceSulu',
                    ],
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()->set('x_commerce_sulu.config', $config);
        $container->parameters()->set(
            'x_commerce_sulu.config.disabled_tools',
            array_values($config['tools']['disabled'])
        );
        $container->parameters()->set('x_commerce_sulu.encryption_key', $config['encryption_key']);
        $container->import('../config/services.php');

        $builder->registerForAutoconfiguration(Tool\ToolInterface::class)->addTag(Tool\ToolInterface::TAG);
        $builder->registerForAutoconfiguration(Shop\ProductSourceInterface::class)
            ->addTag(Shop\ProductSourceInterface::TAG);
    }
}
