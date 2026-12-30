<?php

namespace App\Services\Notifications;

/**
 * Where an order goes, for a message to the staff: the words, and the link of the "Yandex Navigator" button. The address
 * is typed by the customer and may hold a map link: it opens from the button only when it is an address Telegram accepts
 * (a wrong one makes it refuse the message, as a stray mark does); any other is searched for by its words.
 */
final class DeliveryPlace
{
    private function __construct(
        public readonly ?string $text,
        public readonly ?string $url,
    ) {}

    /** @param array<string, mixed>|null $shipping the order's shipping_address */
    public static function of(?string $address, ?array $shipping, string $pin = 'Xaritadagi joylashuv'): self
    {
        $address = trim((string) $address);
        $lat = $shipping['latitude'] ?? null;
        $lng = $shipping['longitude'] ?? null;
        if ($lat && $lng && is_numeric($lat) && is_numeric($lng)) {
            // A pin without an address text still shows as one
            return new self($address !== '' ? $address : $pin, "https://yandex.com/maps/?pt={$lng},{$lat}&z=16&l=map");
        }
        if ($address === '') {
            return new self(null, null);
        }
        if (preg_match('~https?://\S+~', $address, $link) === 1 && self::opens($link[0])) {
            $words = trim((string) preg_replace('/\s+/', ' ', str_replace(['📍 Joylashuv:', 'Joylashuv:', '📍 Lokatsiya:', 'Lokatsiya:', $link[0]], '', $address)));

            return new self($words !== '' ? $words : $pin, $link[0]);
        }

        return new self($address, 'https://yandex.com/maps/?text=' . urlencode(mb_substr($address, 0, 200)));
    }

    /** @return list<list<array{text: string, url: string}>> the button's row, or no row */
    public function buttonRow(): array
    {
        return $this->url === null ? [] : [[['text' => '🗺️ Yandex Navigatorda ochish', 'url' => $this->url]]];
    }

    private static function opens(string $url): bool
    {
        return strlen($url) <= 1000 && filter_var($url, FILTER_VALIDATE_URL) !== false
            && preg_match('~^https?://[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}(:\d{1,5})?([/?#]|$)~i', $url) === 1;
    }
}
