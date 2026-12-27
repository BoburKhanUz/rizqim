<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\DeviceType;

/**
 * Phase 9, C0-S1: the app install a sign-in comes from, as the steps after POST /auth/phone/verify carry it. Only
 * the SHA-256 of `device.uuid` is kept (in the cache entries of the steps and in device_account_links).
 */
final class DeviceInfo
{
    public function __construct(
        public readonly string $uuidHash,
        public readonly ?string $name = null,
        public readonly ?string $platform = null,
        public readonly ?string $appVersion = null,
        public readonly ?string $pushToken = null,
    ) {}

    /**
     * The `device` object of a customer sign-in, or null when it is not a customer app install with a uuid.
     */
    public static function fromInput(mixed $device): ?self
    {
        if (!is_array($device) || ($device['type'] ?? null) !== DeviceType::CUSTOMER_MOBILE->value
            || !is_string($device['uuid'] ?? null) || $device['uuid'] === '') {
            return null;
        }

        $text = fn (string $key): ?string => is_string($device[$key] ?? null) && $device[$key] !== '' ? $device[$key] : null;

        return new self(self::hash($device['uuid']), $text('name'), $text('platform'), $text('app_version'), $text('push_token'));
    }

    public static function hash(string $uuid): string
    {
        return hash('sha256', strtolower($uuid));
    }

    /**
     * What the entry of a step (the cache) keeps of the install. The push token is not kept: an install that came
     * in through a step sends it once it has its session (PUT /devices/{uuid}/push-token).
     *
     * @return array{uuid_hash: string, name: ?string, platform: ?string, app_version: ?string}
     */
    public function toArray(): array
    {
        return ['uuid_hash' => $this->uuidHash, 'name' => $this->name, 'platform' => $this->platform, 'app_version' => $this->appVersion];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self((string) ($data['uuid_hash'] ?? ''), $data['name'] ?? null, $data['platform'] ?? null, $data['app_version'] ?? null);
    }

    /**
     * The install as a bot message, a push or a notice names it. The name the app sent is the sender's own words,
     * read by the account's holder next to "tap here if this was you", so nothing of it may work as a message of
     * its own: letters, digits, spaces and ' ( ) - only (no dot, slash, @, colon or line break: nothing a phone turns
     * into a link or a user name), at most 4 digits between two letters (nothing it turns into a number to call),
     * 30 characters.
     */
    public function label(): string
    {
        return implode(', ', array_filter([$this->safeName() ?? 'Mijoz ilovasi', $this->safePlatform()]));
    }

    public function safeName(): ?string
    {
        $kept = '';
        $digits = 0;
        foreach (mb_str_split((string) preg_replace("/[^\p{L}\p{Nd} '()\-]+/u", ' ', (string) $this->name)) as $char) {
            if (preg_match('/\p{Nd}/u', $char)) {
                if (++$digits > 4) {
                    continue;
                }
            } elseif (preg_match('/\p{L}/u', $char)) {
                $digits = 0;
            }
            $kept .= $char;
        }
        $name = trim(mb_substr(trim((string) preg_replace('/ {2,}/', ' ', $kept)), 0, 30));

        return preg_match('/[\p{L}\p{Nd}]/u', $name) ? $name : null;
    }

    /**
     * One of the two platforms the app is built for, or not named.
     */
    public function safePlatform(): ?string
    {
        $platform = strtolower(trim((string) $this->platform));

        return in_array($platform, ['android', 'ios'], true) ? $platform : null;
    }
}
