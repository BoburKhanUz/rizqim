<?php

namespace App\Services\Push;

/**
 * What a push says: the notification (title, body), the data the app reads when it is tapped and a collapse key that
 * lets a newer push about the same order replace the older one on the phone.
 */
final class PushContent
{
    // Phase 7 (K1). Not promoted: a push queued before they existed is read back with these defaults

    /** The Android notification channel; null: the app's usual one (config push.android_channel_id) */
    public ?string $channelId = null;

    /** Unix time from which the push is worthless: neither sent nor kept by FCM past it; null: FCM's own four weeks */
    public ?int $expiresAt = null;

    /**
     * @param array<string, scalar|null> $data FCM data values are strings; everything is cast to string on the way out
     */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        public readonly ?string $collapseKey = null,
        ?string $channelId = null,
        ?int $expiresAt = null,
    ) {
        $this->channelId = $channelId;
        $this->expiresAt = $expiresAt;
    }

    public function expired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= now()->getTimestamp();
    }

    /**
     * @return array<string, string>
     */
    public function stringData(): array
    {
        $data = [];

        foreach ($this->data as $key => $value) {
            if ($value !== null) {
                $data[(string) $key] = (string) $value;
            }
        }

        return $data;
    }
}
