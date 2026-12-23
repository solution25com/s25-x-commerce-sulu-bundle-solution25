<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Controller;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Solu1\XCommerceSulu\Connection\Capabilities;
use Solu1\XCommerceSulu\Connection\SignedRequests;
use Solu1\XCommerceSulu\Shop\ProductCatalog;
use Solu1\XCommerceSulu\Shop\ShopInfo;
use Solu1\XCommerceSulu\Tool\ToolContext;
use Solu1\XCommerceSulu\Tool\ToolContextFactory;
use Solu1\XCommerceSulu\Tool\ToolException;
use Solu1\XCommerceSulu\Tool\ToolRegistry;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class ToolsController
{
    private const HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];

    private const CONTACT_FIELDS = [
        'name' => 'name',
        'email' => 'email',
        'message' => 'message',
        'phone' => 'phone',
        'topic' => 'subject',
    ];

    public function __construct(
        private readonly WidgetRenderer $widget,
        private readonly ToolContextFactory $contexts,
        private readonly ToolRegistry $tools,
        private readonly ProductCatalog $products,
        private readonly ShopInfo $shopInfo,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ?SignedRequests $signed = null,
        private readonly ?Capabilities $capabilities = null,
    ) {
    }

    public function products(Request $request): JsonResponse
    {
        return $this->run('products', $request, function (ToolContext $context) use ($request): array {
            if ('' !== self::text($request, 'ids', 400)) {
                // The widget reloads cards from the shopper's own domain; a webspace has one domain, so the
                // cards X-Commerce sent are already right and stay as they are.
                return ['products' => []];
            }
            $query = self::text($request, 'query', 200);

            return $this->products->find(
                '' !== $query ? $query : self::text($request, 'q', 200),
                self::number($request, 'limit', ProductCatalog::DEFAULT_LIMIT, 1, ProductCatalog::MAX_PRODUCTS),
                $context->webspaceKey,
                $context->locale,
            );
        });
    }

    public function shopInfo(Request $request): JsonResponse
    {
        return $this->run('shop_info', $request, function (ToolContext $context): array {
            $siteInfo = $this->tools->has('site_info')
                ? $this->tools->call('site_info', [], $context)
                : ['name' => $context->webspaceName, 'locales' => $context->locales];

            return $this->shopInfo->build($siteInfo, $context->webspaceKey, $context->locale);
        });
    }

    public function contact(Request $request): JsonResponse
    {
        $webspace = $this->webspace($request);
        if (null === $webspace || !$this->widget->isActive($webspace->getKey())) {
            return $this->notEnabled();
        }
        if (!self::isJson($request->headers->get('Content-Type'))) {
            return $this->json(['error' => 'invalid', 'fields' => [], 'message' => 'Send the request as JSON.'], 415);
        }

        $body = json_decode($request->getContent() ?: '{}', true);
        $body = \is_array($body) ? $body : [];

        return $this->run('contact', $request, function (ToolContext $context) use ($body, $request): JsonResponse {
            if (!$this->tools->has('contact_form_submit')) {
                throw new ToolException(ToolException::UNKNOWN_TOOL, 'Contact requests are switched off on this site.');
            }
            foreach (['name', 'email', 'phone', 'subject', 'message'] as $field) {
                if (isset($body[$field]) && !\is_string($body[$field])) {
                    return $this->json(['error' => 'invalid_input', 'field' => $field], 400);
                }
            }
            if (true !== ($body['privacy'] ?? null)) {
                // The shopper must agree in the form; a request without that agreement is never sent on.
                return $this->json(['error' => 'invalid', 'fields' => ['privacy']], 422);
            }

            $string = static fn (mixed $value): string => \is_scalar($value) ? trim((string) $value) : '';
            $pageUrl = $string($body['pageUrl'] ?? $request->headers->get('Referer'));

            $result = $this->tools->call('contact_form_submit', array_filter([
                'name' => $string($body['name'] ?? ''),
                'email' => $string($body['email'] ?? ''),
                'message' => $string($body['message'] ?? ''),
                'phone' => $string($body['phone'] ?? ''),
                'topic' => mb_substr($string($body['subject'] ?? ''), 0, 120),
                'page_url' => mb_substr($pageUrl, 0, 500),
                'consent' => true,
            ], static fn (mixed $value): bool => '' !== $value), $context);

            $response = $this->json([], 204);
            if (\is_string($result['reference'] ?? null)) {
                $response->headers->set('X-Contact-Reference', $result['reference']);
            }

            return $response;
        });
    }

    public static function isJson(?string $contentType): bool
    {
        $type = strtolower(trim(explode(';', (string) $contentType)[0]));

        return 'application/json' === $type
            || (str_starts_with($type, 'application/') && str_ends_with($type, '+json'));
    }

    /**
     * @param callable(ToolContext): array<string, mixed> $tool
     */
    /**
     * @param list<array<string, mixed>> $products
     *
     * @return list<array<string, mixed>>
     */
    public static function forXCommerce(array $products): array
    {
        return array_values(array_filter(
            $products,
            static fn (array $product): bool => \is_int($product['priceCents'] ?? null)
                && \is_string($product['currency'] ?? null)
                && 1 === preg_match('/^[A-Z]{3}$/', $product['currency'])
                && str_starts_with((string) ($product['url'] ?? ''), 'https://'),
        ));
    }

    public static function acceptedLocale(Webspace $webspace, string $acceptLanguage): ?string
    {
        $wanted = strtolower(str_replace('-', '_', trim(explode(',', $acceptLanguage)[0])));
        if ('' === $wanted) {
            return null;
        }
        $locales = array_map(
            static fn ($localization): string => $localization->getLocale(),
            $webspace->getAllLocalizations(),
        );
        foreach ([$wanted, explode('_', $wanted)[0]] as $candidate) {
            if (\in_array($candidate, $locales, true)) {
                return $candidate;
            }
        }

        return null;
    }

    private function run(string $name, Request $request, callable $tool): JsonResponse
    {
        $webspace = $this->webspace($request);
        if (null === $webspace || !$this->widget->isActive($webspace->getKey())) {
            return $this->notEnabled();
        }
        $signed = null !== $this->signed && SignedRequests::isSigned($request);
        if ($signed) {
            $verdict = $this->signed->verify($request, $webspace->getKey());
            if ('ok' !== $verdict) {
                return $this->json(['error' => 'unauthorized', 'reason' => $verdict], 401);
            }
        }
        $state = $this->capabilities?->state($webspace->getKey(), $name) ?? Capabilities::ALLOWED;
        if (Capabilities::UNAVAILABLE === $state) {
            return $this->json(
                ['error' => 'assistant_unavailable', 'message' => 'The assistant is not available right now.'],
                503,
            );
        }
        if (Capabilities::ALLOWED !== $state) {
            return $this->json(
                ['error' => 'not_allowed', 'message' => 'The assistant may not do this on this site.'],
                403,
            );
        }

        try {
            $locale = $request->query->get('locale');
            if ((!\is_string($locale) || '' === $locale) && $signed) {
                $locale = self::acceptedLocale($webspace, (string) $request->headers->get('Accept-Language', ''));
            }
            $context = $this->contexts->create(
                $webspace->getKey(),
                \is_string($locale) && '' !== $locale ? $locale : null,
                $request,
                'widget'
            );

            $result = $tool($context);
            if ($result instanceof JsonResponse) {
                return $result;
            }
            if ($signed && \is_array($result['products'] ?? null)) {
                $result['products'] = self::forXCommerce($result['products']);
            }

            return $this->json($result);
        } catch (InvalidInput $e) {
            return $this->json(['error' => 'invalid_input', 'field' => $e->field], 400);
        } catch (BadRequestException) {
            return $this->json(['error' => 'invalid_input'], 400);
        } catch (ToolException $e) {
            return match ($e->reason) {
                ToolException::INVALID_ARGUMENTS => $this->json(
                    ['error' => 'invalid', 'fields' => self::fields($e->details)],
                    422
                ),
                ToolException::UNKNOWN_SITE => $this->json(
                    ['error' => 'invalid', 'fields' => ['locale'], 'message' => $e->getMessage()],
                    422
                ),
                ToolException::UNKNOWN_TOOL => $this->notEnabled(),
                ToolException::RATE_LIMITED => $this->json(
                    ['error' => 'rate_limited', 'message' => $e->getMessage()],
                    429
                ),
                ToolException::UNAVAILABLE => $this->json(
                    ['error' => 'unavailable', 'message' => $e->getMessage()],
                    503
                ),
                default => $this->json(['error' => 'failed', 'message' => $e->getMessage()], $e->httpStatus()),
            };
        } catch (\Throwable $e) {
            // Exception messages can carry what the visitor typed, so only the type is logged.
            $this->logger->error('X-Commerce tool endpoint failed', [
                'tool' => $name,
                'exception' => $e::class,
                'path' => $request->getPathInfo(),
            ]);

            return $this->json(['error' => 'failed', 'message' => 'The site could not do this right now.'], 500);
        }
    }

    /**
     * @param array<string, string> $details
     * @return list<string>
     */
    private static function fields(array $details): array
    {
        $fields = [];
        foreach (array_keys($details) as $argument) {
            if (isset(self::CONTACT_FIELDS[$argument])) {
                $fields[] = self::CONTACT_FIELDS[$argument];
            }
        }

        return array_values(array_unique($fields));
    }

    private static function text(Request $request, string $name, int $maxLength): string
    {
        $value = $request->query->all()[$name] ?? '';
        if (!\is_string($value) || mb_strlen($value) > $maxLength) {
            throw new InvalidInput($name);
        }

        return $value;
    }

    private static function number(Request $request, string $name, int $default, int $min, int $max): int
    {
        $value = $request->query->all()[$name] ?? (string) $default;
        $valid = \is_string($value) && 1 === preg_match('/^\d{1,3}$/', $value);
        if (!$valid || (int) $value < $min || (int) $value > $max) {
            throw new InvalidInput($name);
        }

        return (int) $value;
    }

    private function webspace(Request $request): ?Webspace
    {
        $attributes = $request->attributes->get('_sulu');
        $webspace = \is_object($attributes) && method_exists($attributes, 'getAttribute')
            ? $attributes->getAttribute('webspace')
            : null;

        return $webspace instanceof Webspace ? $webspace : null;
    }

    private function notEnabled(): JsonResponse
    {
        return $this->json(['error' => 'not_enabled', 'message' => 'The assistant is not enabled on this site.'], 404);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse($data, $status, self::HEADERS);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return $response;
    }
}
