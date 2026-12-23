<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Shop;

final class ProductMapper
{
    public const DESCRIPTION_LENGTH = 300;

    private const UNAVAILABLE = '/\b(out of stock|sold out|not available|unavailable|not in stock|discontinued'
        . '|no longer available)\b'
        . '|ausverkauft|vergriffen|nicht (mehr )?(auf lager|verfügbar|lieferbar|erhältlich)|nicht vorrätig/iu';

    /**
     * @param array{
     * price?: string,
     * sku?: string,
     * stock?: string,
     * description?: list<string>,
     * image?: string
     * } $properties
     */
    public function __construct(
        private readonly string $currency = 'EUR',
        private readonly array $properties = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param string|null $imageUrl
     * @return array<string, mixed>
     */
    public function map(string $id, string $title, array $data, ?string $url, ?string $imageUrl = null): array
    {
        $priceCents = self::priceCents($data[$this->properties['price'] ?? 'price'] ?? null);
        $stockText = self::text($data[$this->properties['stock'] ?? 'stock'] ?? null);
        $stock = self::stock($stockText);

        $description = null;
        foreach ($this->properties['description'] ?? ['teaser', 'description'] as $property) {
            $description = self::plain($data[$property] ?? null, self::DESCRIPTION_LENGTH);
            if (null !== $description) {
                break;
            }
        }

        return array_filter([
            'id' => $id,
            'name' => '' !== trim($title) ? trim($title) : (self::text($data['title'] ?? null) ?? $id),
            'priceCents' => $priceCents,
            'currency' => null !== $priceCents ? $this->currency : null,
            'url' => $url,
            'imageUrl' => $imageUrl,
            'available' => self::available($stockText),
            'stock' => $stock,
            'productNumber' => self::text($data[$this->properties['sku'] ?? 'sku'] ?? null),
            'description' => $description,
        ], static fn (mixed $value): bool => null !== $value);
    }

    public function imageId(array $data): ?int
    {
        $value = $data[$this->properties['image'] ?? 'image'] ?? null;
        if (\is_array($value) && array_is_list($value)) {
            $value = $value[0] ?? null;
        }
        if (\is_array($value)) {
            $value = $value['id'] ?? (\is_array($value['ids'] ?? null) ? ($value['ids'][0] ?? null) : null);
        }

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    public static function priceCents(mixed $value): ?int
    {
        if (\is_int($value) || \is_float($value)) {
            return $value >= 0 ? (int) round($value * 100) : null;
        }
        if (!\is_string($value)) {
            return null;
        }

        $number = preg_replace('/[^\d.,]/', '', $value) ?? '';
        $number = rtrim($number, '.,');
        if (str_starts_with($number, '.') || str_starts_with($number, ',')) {
            $number = '0' . $number;
        }
        if ('' === $number || str_contains($value, '-') && preg_match('/-\s*[.,]?\d/', $value)) {
            return null;
        }

        $dot = strrpos($number, '.');
        $comma = strrpos($number, ',');
        if (false !== $dot && false !== $comma) {
            $decimal = $dot > $comma ? '.' : ',';
            $number = str_replace($decimal === '.' ? ',' : '.', '', $number);
        } elseif (false !== $dot || false !== $comma) {
            $decimal = false !== $dot ? '.' : ',';
            $parts = explode($decimal, $number);
            $last = end($parts);
            $decimal = \count($parts) > 2 || 3 === \strlen($last) ? null : $decimal;
            $number = null === $decimal
                ? str_replace(['.', ','], '', $number)
                : implode('.', [implode('', \array_slice($parts, 0, -1)), $last]);
        }
        $number = str_replace(',', '.', $number);

        return is_numeric($number) ? (int) round((float) $number * 100) : null;
    }

    public static function available(?string $stock): bool
    {
        if (null === $stock) {
            return true;
        }
        if (is_numeric($stock)) {
            return (float) $stock > 0;
        }

        return !preg_match(self::UNAVAILABLE, $stock);
    }

    public static function stock(?string $stock): int|string|null
    {
        if (null === $stock) {
            return null;
        }

        return ctype_digit($stock) ? (int) $stock : $stock;
    }

    public static function plain(mixed $value, int $length): ?string
    {
        if (\is_string($value)) {
            $value = (string) preg_replace(
                '#<(/?(p|div|li|ul|ol|h[1-6]|blockquote|tr|td|th)|br)\b[^>]*>#i',
                ' $0',
                $value
            );
            $value = str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($value), \ENT_QUOTES | \ENT_HTML5));
        }
        $text = self::text($value);
        if (null === $text) {
            return null;
        }

        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }

    private static function text(mixed $value): ?string
    {
        if (\is_int($value) || \is_float($value)) {
            $value = (string) $value;
        }
        if (!\is_string($value)) {
            return null;
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return '' === $value ? null : $value;
    }
}
