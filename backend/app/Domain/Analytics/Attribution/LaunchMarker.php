<?php

namespace App\Domain\Analytics\Attribution;

use App\Domain\Analytics\StartKind;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * T3 step 4 (design 4.3): what the customer's latest sign-in was launched by, as the server read it from Telegram's
 * signed initData: a campaign or a store link. Kept for a few hours in the limiter's cache store, keyed by the user id.
 *
 * It is the only thing an `app_open` event's campaign / store claim is checked against (EventIngestor): the Mini App
 * sends its own `start_kind`, and without the marker anyone could claim any campaign. Written only when attribution is
 * on (AttributionRecorder::launch) and only for a launch that resolved; no personal data beyond the user id in the key.
 *
 * One-shot: the first app_open whose claim matches takes the marker (EventIngestor forgets it), so the same launch
 * cannot be claimed again for the rest of the marker's hours; and a campaign / store launch that resolves to nothing
 * forgets the marker an earlier launch left. A launch without any link does not touch the cache (an ordinary sign-in
 * costs nothing), so a marker nobody claimed lives until it expires or the next linked launch.
 */
final class LaunchMarker
{
    /**
     * @return array{kind: string, campaign_id: int|null, store_id: int|null}|null
     */
    public static function get(int $userId): ?array
    {
        $value = self::store()->get(self::key($userId));
        if (!is_array($value) || !is_string($value['kind'] ?? null)) {
            return null;
        }

        return [
            'kind' => $value['kind'],
            'campaign_id' => is_int($value['campaign_id'] ?? null) ? $value['campaign_id'] : null,
            'store_id' => is_int($value['store_id'] ?? null) ? $value['store_id'] : null,
        ];
    }

    public static function put(int $userId, Touch $touch): void
    {
        if (!in_array($touch->kind, [StartKind::CAMPAIGN, StartKind::STORE], true)) {
            return;
        }
        self::store()->put(self::key($userId), [
            'kind' => $touch->kind->value,
            'campaign_id' => $touch->campaignId,
            'store_id' => $touch->storeId,
        ], now()->addHours(max(1, (int) config('analytics.attribution.launch_marker_hours', 12))));
    }

    /** Whether there was a marker to forget */
    public static function forget(int $userId): bool
    {
        return (bool) self::store()->forget(self::key($userId));
    }

    public static function key(int $userId): string
    {
        return 'analytics:launch:' . $userId;
    }

    private static function store(): Repository
    {
        return Cache::store(config('cache.limiter'));
    }
}
