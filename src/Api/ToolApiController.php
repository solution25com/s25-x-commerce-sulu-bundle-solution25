<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Api;

use Composer\InstalledVersions;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Tool\ToolContextFactory;
use Solu1\XCommerceSulu\Tool\ToolException;
use Solu1\XCommerceSulu\Tool\ToolRegistry;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ToolApiController
{
    public const CONTRACT_VERSION = '1.0';

    private const HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'];

    public function __construct(
        private readonly ApiAuthenticator $authenticator,
        private readonly ToolRegistry $tools,
        private readonly ToolContextFactory $contexts,
        private readonly ContentIndex $content,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function status(Request $request): JsonResponse
    {
        if (null !== $denied = $this->deny($request)) {
            return $denied;
        }

        return $this->json([
            'ok' => true,
            'contract' => self::CONTRACT_VERSION,
            'platform' => 'sulu',
            'versions' => [
                'sulu' => $this->version('sulu/sulu'),
                'bundle' => $this->version('solution25/x-commerce-sulu-bundle'),
                'php' => \PHP_VERSION,
            ],
            'search' => $this->content->isAvailable(),
            'sites' => array_map(static fn (Webspace $webspace): array => [
                'webspace' => $webspace->getKey(),
                'name' => $webspace->getName(),
                'locales' => array_map(
                    static fn ($localization): string => $localization->getLocale(),
                    $webspace->getAllLocalizations()
                ),
            ], $this->contexts->enabledWebspaces()),
            'tools' => array_column($this->tools->describe(), 'name'),
            'time' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        if (null !== $denied = $this->deny($request)) {
            return $denied;
        }

        return $this->json(['tools' => $this->tools->describe()]);
    }

    public function call(Request $request, string $name): JsonResponse
    {
        if (null !== $denied = $this->deny($request)) {
            return $denied;
        }

        $body = json_decode($request->getContent() ?: '{}', true);
        if (!\is_array($body)) {
            return $this->error(
                new ToolException(ToolException::INVALID_ARGUMENTS, 'The request body must be a JSON object.')
            );
        }

        $started = hrtime(true);

        try {
            $context = $this->contexts->create(
                $this->string($body['webspace'] ?? $request->query->get('webspace')),
                $this->string($body['locale'] ?? $request->query->get('locale')),
                $request,
            );

            $result = $this->tools->call($name, $body['arguments'] ?? [], $context);
        } catch (ToolException $e) {
            $this->logger->info('X-Commerce tool call refused.', ['tool' => $name, 'reason' => $e->reason]);

            return $this->error($e);
        }

        $this->logger->info('X-Commerce tool call.', [
            'tool' => $name,
            'webspace' => $context->webspaceKey,
            'locale' => $context->locale,
            'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);

        return $this->json([
            'tool' => $name,
            'webspace' => $context->webspaceKey,
            'locale' => $context->locale,
            'result' => $result,
        ]);
    }

    private function deny(Request $request): ?JsonResponse
    {
        if (!$this->authenticator->isEnabled()) {
            throw new NotFoundHttpException();
        }

        if ($this->authenticator->isAuthenticated($request)) {
            return null;
        }

        $response = $this->json(
            ['error' => ['reason' => 'unauthenticated', 'message' => 'A valid bearer token is required.']],
            401
        );
        $response->headers->set('WWW-Authenticate', 'Bearer realm="x-commerce"');

        return $response;
    }

    private function error(ToolException $e): JsonResponse
    {
        return $this->json(['error' => $e->toArray()], $e->httpStatus());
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

    private function string(mixed $value): ?string
    {
        return \is_string($value) && '' !== $value ? $value : null;
    }

    private function version(string $package): ?string
    {
        return InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
    }
}
