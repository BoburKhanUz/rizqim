<?php

namespace App\Domain\Landing;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Wave P, step 5 (docs/ANALYTICS_PLAN.md 4.2, A.3): the rizqim.uz page-visit counter, `landing_daily_visits`.
 *
 * One upsert of a daily counter per visit; nothing personal is stored (no cookie, identifier, address or
 * User-Agent). The caller answers 204 whatever happens here: a refused, bot-like or malformed body is simply not
 * counted, and a failure of the counter never reaches the visitor.
 *
 * - Values are lower-cased, cut to 32 characters (referrer host 64) and reduced to [a-z0-9_.-]; `path` must be one of
 *   PATHS (query, trailing slash and `.html` removed), `lang` uz or ru, `ref` is reduced to its host.
 * - A bot-like User-Agent (BOT_UA) is counted nowhere.
 * - Cardinality guard: at most config analytics.landing.max_new_dimension_rows_per_day new rows with a utm or referrer
 *   dimension a day (a counter in the limiter's cache store, and per address a sub-budget of
 *   max_new_dimension_rows_per_day_per_ip, 20, keyed by an HMAC of the address); past either utm_* and referrer_host collapse to OTHER, so a
 *   flood of random values cannot grow the table without bound.
 */
final class LandingVisits
{
    public const PATHS = ['/', '/hamkor', '/maxfiylik', '/shartlar'];

    /** Case-insensitive: the plan's `bot|crawl|spider|headless|preview` */
    public const BOT_UA = '/bot|crawl|spider|headless|preview/i';

    /** The value of a dimension past the day's cardinality cap */
    public const OTHER = 'other';

    /** The characters a utm value or host may keep (public: validation rules of the application form use it) */
    public const VALUE_REGEX = '/^[a-z0-9_.-]+$/';

    /** Largest body that is read at all (nginx refuses a bigger one first) */
    public const MAX_BODY_BYTES = 2048;

    public static function enabled(): bool
    {
        return (bool) config('analytics.landing.enabled', false);
    }

    /**
     * Counts the visit described by the request, when it is to be counted. Never throws.
     */
    public static function record(Request $request): bool
    {
        if (! self::enabled()) {
            return false;
        }

        try {
            if (preg_match(self::BOT_UA, (string) $request->userAgent()) === 1) {
                return false;
            }
            if (strlen((string) $request->getContent()) > self::MAX_BODY_BYTES) {
                return false;
            }
            $body = $request->json()->all();
            $row = self::dimensions($body, $request->getHost());
            if ($row === null) {
                return false;
            }

            $date = now('Asia/Tashkent')->toDateString();
            $row = self::guarded($row, $date, (string) $request->ip());
            DB::table('landing_daily_visits')->upsert(
                [[...$row, 'date' => $date, 'visits' => 1]],
                ['date', 'path', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer_host', 'lang'],
                ['visits' => DB::raw('landing_daily_visits.visits + 1')],
            );

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * The normalised dimensions of a body, or null when the visit is not countable (path outside the allowlist).
     *
     * @param  array<mixed>  $body
     * @return array{path: string, utm_source: string, utm_medium: string, utm_campaign: string, referrer_host: string, lang: string}|null
     */
    public static function dimensions(array $body, string $ownHost = ''): ?array
    {
        $path = self::path($body['path'] ?? null);
        if ($path === null) {
            return null;
        }
        $lang = is_string($body['lang'] ?? null) ? strtolower(substr($body['lang'], 0, 2)) : '';
        $host = self::host($body['ref'] ?? null);

        return [
            'path' => $path,
            'utm_source' => self::value($body['utm_source'] ?? null),
            'utm_medium' => self::value($body['utm_medium'] ?? null),
            'utm_campaign' => self::value($body['utm_campaign'] ?? null),
            // Our own pages (a visitor moving between them) are no referrer
            'referrer_host' => $host === self::bareHost($ownHost) ? '' : $host,
            'lang' => in_array($lang, ['uz', 'ru'], true) ? $lang : '',
        ];
    }

    /** Lower-cased, [a-z0-9_.-] only, at most $max characters; '' for anything that is not a string */
    public static function value(mixed $value, int $max = 32): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = preg_replace('/[^a-z0-9_.-]+/', '', strtolower(substr($value, 0, 256))) ?? '';

        return substr($value, 0, $max);
    }

    private static function path(mixed $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }
        // Cut at the first ? or # (strtok would skip leading delimiters: "?/hamkor" must not count as /hamkor)
        $path = strtolower(preg_split('/[?#]/', substr($path, 0, 200), 2)[0]);
        $path = preg_replace('/\.html$/', '', $path) ?? '';
        $path = $path === '/index' ? '/' : $path;
        $path = $path === '/' ? '/' : rtrim($path, '/');

        return in_array($path, self::PATHS, true) ? $path : null;
    }

    /** The host of a referrer URL (or a bare host), without `www.`, port and credentials; '' when there is none */
    private static function host(mixed $ref): string
    {
        if (! is_string($ref) || $ref === '') {
            return '';
        }
        $ref = substr($ref, 0, 512);
        $host = parse_url(str_contains($ref, '://') ? $ref : '//' . $ref, PHP_URL_HOST);
        // A host with a character outside the allowed set is no host (never a mangled one)
        if (! is_string($host) || preg_match(self::VALUE_REGEX, strtolower($host)) !== 1) {
            return '';
        }

        return self::bareHost(self::value($host, 64));
    }

    private static function bareHost(string $host): string
    {
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /**
     * The cardinality guard: the first request of a tuple with a utm or referrer dimension on a day spends one of the
     * day's new rows; past the cap the tuple collapses to OTHER (and its marker is dropped, so it spends nothing more).
     *
     * @param  array{path: string, utm_source: string, utm_medium: string, utm_campaign: string, referrer_host: string, lang: string}  $row
     * @return array{path: string, utm_source: string, utm_medium: string, utm_campaign: string, referrer_host: string, lang: string}
     */
    private static function guarded(array $row, string $date, string $ip): array
    {
        $dimensions = [$row['utm_source'], $row['utm_medium'], $row['utm_campaign'], $row['referrer_host']];
        if (implode('', $dimensions) === '') {
            return $row;
        }

        $cache = Cache::store(config('cache.limiter'));
        $seen = LandingLimits::seenKey($date, sha1(implode('|', $row)));
        if (! $cache->add($seen, 1, now()->addDays(2))) {
            return $row;
        }

        // The address's own sub-budget first, so one address cannot spend the day's whole budget
        $mine = LandingLimits::newByIpKey($date, $ip);
        $cache->add($mine, 0, now()->addDays(2));
        if ((int) $cache->increment($mine) <= (int) config('analytics.landing.max_new_dimension_rows_per_day_per_ip', 20)) {
            $counter = LandingLimits::newRowsKey($date);
            $cache->add($counter, 0, now()->addDays(2));
            if ((int) $cache->increment($counter) <= (int) config('analytics.landing.max_new_dimension_rows_per_day', 2000)) {
                return $row;
            }
        }

        $cache->forget($seen);

        return [...$row, 'utm_source' => self::OTHER, 'utm_medium' => self::OTHER, 'utm_campaign' => self::OTHER, 'referrer_host' => self::OTHER];
    }
}
