<?php

namespace App\Domain\ClientErrors;

use Illuminate\Support\Facades\Cache;

/**
 * Wave P, step 6: counters of the error reports, in the cache (Redis in production), numbers only:
 *
 * - per app and minute: the reports that count for the `client_errors` alert (ClientErrorsCheck reads its window);
 *   reports of a muted group are not counted;
 * - per group and hour: every report of the group. It caps the samples stored in an hour and gives the list its
 *   "last 24 hours" figure (client_error_reports holds only the stored samples, so it cannot);
 * - per app and hour: the new groups opened (the cap on made-up fingerprints).
 *
 * A flushed cache loses these counts (the alert window and the 24 hour figures start again); the groups' totals are in
 * the database.
 */
final class ClientErrorCounters
{
    /** The longest window a rule can read (AlertKind::CLIENT_ERRORS fields), in minutes */
    public const MAX_WINDOW = 1440;

    private const HOUR_TTL = 25 * 3600;

    /** Counts $reports reports of the app for the alert */
    public function recordApp(ClientErrorApp $app, int $reports): void
    {
        self::add(self::appKey($app, self::minute()), $reports, (self::MAX_WINDOW + 5) * 60);
    }

    /** The app's counted reports of the last $windowMinutes minutes (the current one included) */
    public function appCount(ClientErrorApp $app, int $windowMinutes): int
    {
        $window = max(1, min(self::MAX_WINDOW, $windowMinutes));
        $now = self::minute();
        $keys = [];
        for ($minute = $now - $window + 1; $minute <= $now; $minute++) {
            $keys[] = self::appKey($app, $minute);
        }

        return self::sum($keys);
    }

    /** Adds $reports to the group's hour and returns the hour's count after it */
    public function recordGroup(int $groupId, int $reports): int
    {
        return self::add(self::groupKey($groupId, self::hour()), $reports, self::HOUR_TTL);
    }

    /**
     * Every report of each group in the last 24 hours (the current hour and the 23 before it).
     *
     * @param  list<int>  $groupIds
     * @return array<int, int>
     */
    public function last24h(array $groupIds): array
    {
        $now = self::hour();
        $keys = [];
        foreach ($groupIds as $groupId) {
            for ($hour = $now - 23; $hour <= $now; $hour++) {
                $keys[self::groupKey($groupId, $hour)] = $groupId;
            }
        }
        $counts = array_fill_keys($groupIds, 0);
        // One read of the whole page's keys
        foreach ($keys === [] ? [] : Cache::many(array_keys($keys)) as $key => $value) {
            $counts[$keys[$key]] += (int) $value;
        }

        return $counts;
    }

    /** Counts one new group of the app in this hour and returns the hour's count after it */
    public function recordNewGroup(ClientErrorApp $app): int
    {
        return self::add('client-errors:new-groups:' . $app->value . ':' . self::hour(), 1, 2 * 3600);
    }

    private static function add(string $key, int $by, int $ttl): int
    {
        Cache::add($key, 0, $ttl);

        return (int) Cache::increment($key, max(1, $by));
    }

    /**
     * @param  list<string>  $keys
     */
    private static function sum(array $keys): int
    {
        return (int) array_sum(array_map('intval', array_filter(Cache::many($keys), fn ($value) => $value !== null)));
    }

    private static function minute(): int
    {
        return (int) floor(now()->getTimestamp() / 60);
    }

    private static function hour(): int
    {
        return (int) floor(now()->getTimestamp() / 3600);
    }

    private static function appKey(ClientErrorApp $app, int $minute): string
    {
        return "client-errors:app:{$app->value}:{$minute}";
    }

    private static function groupKey(int $groupId, int $hour): string
    {
        return "client-errors:group:{$groupId}:{$hour}";
    }
}
