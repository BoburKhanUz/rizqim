<?php

namespace App\Domain\ClientErrors;

use App\Support\SentryScrubber;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.4): everything an app's error report says is cleaned here before it is
 * stored or grouped. An error message, a stack or a route is free text written by code we do not control at run time
 * (a thrown string may quote a form field), so the rules are broader than Sentry's. In order (text()):
 *
 * 1. normalise: valid UTF-8, NFKC (full-width digits become plain ones), every Unicode space a plain space, control
 *    and invisible characters removed, `%20` and nested `%25` decoded: one spelling for every rule after it;
 * 2. the query string and fragment after anything that looks like a URL (a scheme is not needed), keeping a stack
 *    frame's `:line:column`; a query with `key=value` pairs is removed to the end of its line (a value may hold
 *    spaces);
 * 3. what Telegram says about a person: `user=...` of initData (however often it was percent-encoded), pairs of
 *    personal names (`"first_name":"..."`, `name: ...`, `address=...`), `@handles` and t.me links;
 * 4. SentryScrubber::scrubString: Bearer/Basic values, Sanctum tokens, Telegram bot tokens and initData, one-time
 *    codes, `key=value` pairs of sensitive names, +998 and international phone numbers, card numbers;
 * 5. e-mail addresses, JWTs, long hex strings and long random-looking tokens;
 * 6. any run of digit groups joined by spaces, dots, dashes, slashes or brackets that holds seven or more digits: a
 *    phone number in any spelling, a card number (no Luhn check), a Telegram id, an account number, a date. Only a
 *    frame's `:line:column` is kept.
 *
 * What it cannot know is a person's name or a street inside a sentence: the apps must not put them in an error
 * (docs/API.md "Ilova xatolari"), and the samples are read only by the RIZQIM team and dropped after two months.
 *
 * Static and pure: no I/O. A result is cut to its byte limit on a character boundary AFTER the scrubbing. Input over
 * MAX_INPUT_BYTES is cut before it (the work per field is bounded) and then loses its last words after it, so half a
 * secret at the cut is never left. Every pattern is linear in the input (anchored starts, possessive quantifiers);
 * a pattern that fails all the same empties the text (never the unscrubbed input).
 */
final class ClientErrorScrubber
{
    public const MASK = SentryScrubber::MASK;

    /** Input longer than this is cut before the regular expressions run (bounds the work per field) */
    private const MAX_INPUT_BYTES = 32768;

    /** After a cut input was scrubbed, this much of its end is dropped (back to a space): what a secret may have lost */
    private const CUT_TAIL_BYTES = 96;

    /**
     * The context keys an app may send (docs/API.md "Ilova xatolari"): facts about the app and the device, never about
     * a person. Any other key is dropped whatever it holds.
     */
    public const CONTEXT_KEYS = [
        'screen', 'route', 'component', 'action', 'online', 'locale', 'app_version', 'build', 'status', 'status_code', 'method',
        'endpoint', 'connection', 'retry', 'count', 'device_model', 'os', 'os_version', 'orientation', 'memory_mb', 'offline_queue', 'paired',
    ];

    /** Context keys that hold a row id: a whole number from 1 to 99 999 999 or nothing (shorter than a phone number with its operator code or a Telegram id) */
    public const CONTEXT_ID_KEYS = ['branch_id', 'order_id'];

    private const CONTEXT_ID_MAX = 99_999_999;

    /** A plain number of the context: below seven digits, as in free text */
    private const CONTEXT_NUMBER_MAX = 999_999;

    /** As PostgreSQL will store it (storedBytes()); the column's CHECK allows 2048 */
    private const CONTEXT_MAX_BYTES = 1024;

    private const CONTEXT_VALUE_BYTES = 120;

    /** What a release may be called before its number, and after it */
    private const RELEASE_PREFIX = 'v|web|app|pos|miniapp|partner|admin|cashier|waiter|kds|display|android|ios|release|build';

    private const RELEASE_TAG = 'alpha|beta|rc|dev|pre|build|hotfix|staging|prod|debug|release';

    private const PLATFORMS = 'web|android|ios|windows|linux|macos|sunmi|unknown|tdesktop|weba|webk|webz|unigram';

    /**
     * Names whose value is about a person, in a `"name":"value"`, `name: value` or `name=value` pair: anything ending
     * in name, address, phone or (e-)mail (first_name, displayName, delivery_address, customer_phone...) and their
     * Uzbek forms. Wider than needed on purpose: `file_name: x` is masked too.
     */
    private const PERSONAL_PAIR = '[A-Za-z_\-]{0,24}(?:name|address|phone|e-?mail|manzil|telefon)|fio|ism|familiya';

    /** Stands for a mask that was already in the text while the rules run (text()) */
    private const HELD = "\u{E000}";

    /** Marks "the rest of this line goes" while the query strings are removed (queries()) */
    private const TO_LINE_END = "\u{E001}";

    /** Free text (a message, a stack), scrubbed and cut to $maxBytes */
    public static function text(string $value, int $maxBytes): string
    {
        [$value, $cut] = self::normalise($value, true);
        if ($value === '') {
            return '';
        }
        // A mask already in the text (scrubbed once before) is held aside, so no rule reads it as a value again.
        // The placeholder is a private-use character normalise() has just removed from the input: it cannot be forged
        $value = str_replace(self::MASK, self::HELD, $value);

        $value = self::queries($value);
        // The masks just written are held aside too: Sentry's `key: value` rule would read `[Filtered` as a value
        $value = str_replace(self::MASK, self::HELD, self::people($value));
        $value = SentryScrubber::scrubString($value);

        // JSON Web Tokens (header.payload.signature, base64url)
        $value = self::replace('/\beyJ[A-Za-z0-9_-]{5,}+\.[A-Za-z0-9_-]{5,}+(?:\.[A-Za-z0-9_-]*+)?/', self::MASK, $value);
        // E-mail addresses (a Firefox frame is `fn@https://host/...`: no dot before the next separator, so it stays)
        $value = self::replace('/(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]++@[\p{L}\p{N}\-]++(?:\.[\p{L}\p{N}\-]++)++/u', self::MASK, $value);
        // Telegram: t.me links and @handles (not a frame's `@https://...`, not a package scope `/@scope/...`)
        $value = self::replace('~(?<![\p{L}\p{N}.\-])(t\.me|telegram\.me|telegram\.dog)/[^\s"\'<>()]*+~iu', '$1/' . self::MASK, $value);
        $value = self::replace('~(?<![\p{L}\p{N}_@./])@[A-Za-z][A-Za-z0-9_]{3,31}+(?![\w.\-]*+://)~u', self::MASK, $value);
        // Long hex strings (hashes, tokens, signatures) and long random-looking tokens that hold a digit
        $value = self::replace('/(?<![A-Za-z0-9])[A-Fa-f0-9]{32,}+(?![A-Za-z0-9])/', self::MASK, $value);
        $value = self::replace('/(?<![A-Za-z0-9_\-])(?=[A-Za-z_\-]*+\d)(?=[0-9_\-]*+[A-Za-z])[A-Za-z0-9_\-]{40,}+/', self::MASK, $value);
        // Digit groups: a frame position (:line:column) is matched first and kept; any other run of digits joined by
        // spaces, dots, dashes, slashes or brackets with seven or more digits in all is masked
        $value = self::replaceCallback(
            '/(:\d{1,7}:\d{1,7}(?!\d))|(?<!\d)[+(]{0,2}+\d++(?:[ .\-\/()]{1,3}+\d++)*+/u',
            function (array $match): string {
                if (($match[1] ?? '') !== '') {
                    return $match[0];
                }

                return preg_match_all('/\d/u', $match[0]) >= 7 ? self::MASK : $match[0];
            },
            $value,
        );

        $value = str_replace(self::HELD, self::MASK, $value);
        if ($cut) {
            $value = self::dropTail($value);
        }

        return self::cut($value, $maxBytes);
    }

    /**
     * A short label (an error type): scrubbed, one line, a plain character set only. Null when nothing is left.
     */
    public static function label(mixed $value, int $maxBytes): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        // Scrubbed whole, then cut (never the other way round)
        $value = self::text($value, self::MAX_INPUT_BYTES);
        $value = trim(self::replace('/\s++/', ' ', self::replace('/[^A-Za-z0-9_.$<>:\[\] \-]/', ' ', $value)));

        return $value === '' ? null : rtrim(self::cut($value, $maxBytes));
    }

    /**
     * A release: a version (`1.4.2`, `1.4.2+57`, `2.3.1-beta.2`, `web-1.4.2`, `v1.4`: at most six digits in all) or a
     * git commit (7 to 12 hex characters, or all 40, with a letter among them). Anything else is not kept: a phone
     * number, a name and a secret all fail the shape.
     */
    public static function release(mixed $value): ?string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 40) {
            return null;
        }
        if (preg_match('/^(?:[0-9a-f]{7,12}|[0-9a-f]{40})\z/', $value) === 1) {
            return preg_match('/[a-f]/', $value) === 1 ? $value : null;
        }
        $shape = '/^(?:(?:' . self::RELEASE_PREFIX . ')[ \-]?)?\d{1,4}(?:\.\d{1,4}){0,3}(?:[+\-](?:(?:' . self::RELEASE_TAG . ')[.\-]?)?\d{0,5})?\z/';
        if (strlen($value) > 32 || preg_match($shape, $value) !== 1 || preg_match('/[+\-]\z/', $value) === 1 || preg_match_all('/\d/', $value) > 6) {
            return null;
        }

        return $value;
    }

    /**
     * A platform: one of a list (web, android, ios, windows, linux, macos, sunmi, unknown and Telegram's own names),
     * lower-cased, with an optional short version (`android 14`, `ios 17.2`). Anything else is not kept.
     */
    public static function platform(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 32) {
            return null;
        }
        $value = strtolower($value);

        return preg_match('/^(?:' . self::PLATFORMS . ')(?: \d{1,2}(?:\.\d{1,2}){0,2})?\z/', $value) === 1 ? $value : null;
    }

    /**
     * Where the error happened, as a route: no scheme or host, no query string or fragment. A segment stays only when
     * it is plainly part of the app: short, ASCII letters with `_` `-` `~`. A number becomes `:id`, a UUID `:uuid`, a
     * percent-encoded or non-ASCII segment `:enc`, and anything with a digit, a dot, an `@` or 16 and more characters
     * (a name, a login, an invite or reset token) `:token`. `v1` and a screen's class name (`OrderDetailsScreen`) stay.
     */
    public static function path(mixed $value, int $maxBytes = 200): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = self::cut(self::normalise($value, false)[0], 2048);
        // scheme://host, or //host (a protocol-relative URL), with its user info
        $value = self::replace('~^(?:[a-z][a-z0-9+.\-]*+:)?//[^/?#]*+~i', '', $value);
        $value = self::replace('~^[a-z][a-z0-9+.\-]*+:(?=/)~i', '', $value);
        $value = trim(self::replace('/[?#].*+$/s', '', $value));
        if ($value === '') {
            return null;
        }

        $segments = [];
        foreach (explode('/', $value) as $segment) {
            if ($segment === '') {
                $segments[] = '';
            } elseif (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $segment) === 1) {
                $segments[] = ':uuid';
            } elseif (preg_match('/^\+?\d++\z/', $segment) === 1) {
                $segments[] = ':id';
            } elseif (preg_match('/^v\d{1,2}\z/', $segment) === 1 || preg_match('/^[A-Z][A-Za-z]{0,39}(?:Screen|Page|View|Dialog|Sheet|Tab)\z/', $segment) === 1) {
                $segments[] = $segment;
            } elseif (preg_match('/[^A-Za-z0-9_\-.~@+]/', $segment) === 1) {
                $segments[] = ':enc';
            } elseif (strlen($segment) >= 16 || preg_match('/[\d.@+]/', $segment) === 1) {
                $segments[] = ':token';
            } else {
                $segments[] = $segment;
            }
        }

        return self::cut(implode('/', $segments), $maxBytes);
    }

    /**
     * The report's context: only the keys of CONTEXT_KEYS and CONTEXT_ID_KEYS, with a plain value each: a boolean, a
     * number below seven digits (a row id: a whole number up to eight), or a short text scrubbed as text(). A longer
     * number, a nested value, null and every other key are dropped. At most 1 KB as PostgreSQL stores it (keys are
     * dropped from the end until it fits). Null when nothing is left.
     *
     * @return array<string, bool|float|int|string>|null
     */
    public static function context(mixed $context): ?array
    {
        if (!is_array($context) || $context === [] || array_is_list($context)) {
            return null;
        }

        $clean = [];
        foreach ($context as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if (in_array($key, self::CONTEXT_ID_KEYS, true)) {
                if (is_string($value) && preg_match('/^[1-9]\d{0,7}\z/', $value) === 1) {
                    $value = (int) $value;
                }
                if (is_int($value) && $value >= 1 && $value <= self::CONTEXT_ID_MAX) {
                    $clean[$key] = $value;
                }
            } elseif (!in_array($key, self::CONTEXT_KEYS, true)) {
                continue;
            } elseif (is_bool($value)) {
                $clean[$key] = $value;
            } elseif (is_int($value)) {
                if (abs($value) <= self::CONTEXT_NUMBER_MAX) {
                    $clean[$key] = $value;
                }
            } elseif (is_float($value)) {
                // Never written out long: 1e300 would be 300 digits in jsonb
                if (is_finite($value) && abs($value) <= self::CONTEXT_NUMBER_MAX) {
                    $clean[$key] = round($value, 3);
                }
            } elseif (is_string($value)) {
                $text = rtrim(self::text($value, self::CONTEXT_VALUE_BYTES));
                if ($text !== '') {
                    $clean[$key] = $text;
                }
            }
            // Nested values and null are not kept
        }

        while ($clean !== [] && self::storedBytes($clean) > self::CONTEXT_MAX_BYTES) {
            array_pop($clean);
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * The JSON the context is stored from (ClientErrorIngestor).
     *
     * @param  array<string, bool|float|int|string>  $context
     */
    public static function contextJson(array $context): string
    {
        return (string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * The size of a cleaned context as PostgreSQL measures it (octet_length(context::text)): jsonb writes a space
     * after every `:` and `,`, so two bytes a pair more than compact JSON, less one. Holds for what context() returns:
     * a flat map of short strings, booleans and short numbers.
     *
     * @param  array<string, bool|float|int|string>  $context
     */
    public static function storedBytes(array $context): int
    {
        return $context === [] ? 2 : strlen(self::contextJson($context)) + 2 * count($context) - 1;
    }

    /**
     * What makes two reports the same error: the app, the type and the first five stack frames, each without its
     * host, position, build hashes and numbers (they change with every release). Without a recognisable frame, the
     * message with its numbers and quoted values blanked. Computed from scrubbed text only.
     */
    public static function fingerprint(string $app, string $type, string $stack, string $message): string
    {
        $frames = self::frames($stack);
        if ($frames === []) {
            $normalised = (string) preg_replace('/"[^"]*"|\'[^\']*\'|`[^`]*`/', '?', $message);
            $normalised = (string) preg_replace('/\d+/', '0', $normalised);
            $frames = ['message:' . self::cut(trim((string) preg_replace('/\s+/', ' ', $normalised)), 200)];
        }

        return sha1($app . '|' . $type . '|' . implode("\n", $frames));
    }

    /**
     * The first five frames of a JavaScript (V8, Firefox, Safari) or Dart stack, normalised.
     *
     * @return list<string>
     */
    public static function frames(string $stack): array
    {
        $frames = [];
        foreach (preg_split('/\R/', $stack) ?: [] as $line) {
            $line = trim(self::cut($line, 1000));
            // V8: "at fn (url:1:2)"; Firefox/Safari: "fn@url:1:2"; Dart: "#0 fn (package:app/x.dart:1:2)"
            if ($line === '' || preg_match('/^(?:at\s|#\d+\s)|@|^[\w$.<>]+\s*\(.*:\d+/', $line) !== 1) {
                continue;
            }
            $line = (string) preg_replace('/^#\d+\s+/', '', $line);
            $line = (string) preg_replace('~(?<![a-z0-9+.\-])[a-z][a-z0-9+.\-]*+://[^/\s)]*+~i', '', $line);
            $line = (string) preg_replace('/(?::\d++)++(?:(?=\)|$|\s)|(*SKIP)(*FAIL))/', '', $line);
            $line = (string) preg_replace('/[0-9a-f]{8,}/i', '*', str_replace(self::MASK, '*', $line));
            $line = (string) preg_replace('/\d+/', '0', $line);
            $frames[] = self::cut(trim((string) preg_replace('/\s+/', ' ', $line)), 200);
            if (count($frames) === 5) {
                break;
            }
        }

        return $frames;
    }

    /** Cuts to $maxBytes on a UTF-8 character boundary */
    public static function cut(string $value, int $maxBytes): string
    {
        return strlen($value) <= $maxBytes ? $value : mb_strcut($value, 0, $maxBytes, 'UTF-8');
    }

    /**
     * One spelling for the rules: valid UTF-8, NFKC, plain spaces, no control or invisible characters, bounded. With
     * $decode, `%20` is a space and `%25` (a value percent-encoded again) is undone up to three times.
     *
     * @return array{0: string, 1: bool} the text, and whether the input was cut to MAX_INPUT_BYTES
     */
    private static function normalise(string $value, bool $decode): array
    {
        $cut = strlen($value) > self::MAX_INPUT_BYTES;
        if ($cut) {
            $value = substr($value, 0, self::MAX_INPUT_BYTES);
        }
        $value = mb_scrub($value, 'UTF-8');
        // Full-width and other compatibility forms of digits, letters and signs become the plain ones
        if (class_exists(\Normalizer::class)) {
            $normal = \Normalizer::normalize($value, \Normalizer::FORM_KC);
            $value = is_string($normal) ? $normal : '';
        } else {
            $value = self::replaceCallback('/[\x{FF01}-\x{FF5E}]/u', fn (array $m) => mb_chr(mb_ord($m[0], 'UTF-8') - 0xFEE0, 'UTF-8'), $value);
        }
        // Every Unicode space is a plain one; control, format (zero-width) and private-use characters go
        $value = self::replace('/[\p{Zs}\x{2028}\x{2029}]/u', ' ', $value);
        $value = self::replace('/[^\P{C}\n\t]/u', '', $value);
        if ($decode && str_contains($value, '%')) {
            for ($i = 0; $i < 3 && str_contains($value, '%25'); $i++) {
                $value = str_replace('%25', '%', $value);
            }
            $value = str_ireplace(['%20', '%C2%A0', '%2B'], [' ', ' ', '+'], $value);
        }
        // A long run of white space helps nobody and is what makes a `\s*x\s*` pattern slow
        $value = self::replace('/(\s{16})\s++/', '$1', $value);
        if (strlen($value) > self::MAX_INPUT_BYTES) {
            // NFKC can make the text longer
            $value = self::cut($value, self::MAX_INPUT_BYTES);
            $cut = true;
        }

        return [trim($value), $cut];
    }

    /**
     * Query strings and fragments. After a token that looks like a URL (it has a `/` or a `.tld`) the `?...` or `#...`
     * goes; when the query has `key=value` pairs it goes after any token, and with it the rest of the line (a value may
     * hold spaces: `?name=Ali Valiyev&addr=...`). A stack frame's trailing `:line:column` is kept.
     */
    private static function queries(string $value): string
    {
        if (!str_contains($value, '?') && !str_contains($value, '#')) {
            return $value;
        }
        $value = self::replaceCallback(
            '~(?<![^\s"\'<>()])([^\s?#"\'<>()]*+)[?#]([^\s"\'<>()]*+)~u',
            function (array $match): string {
                [$whole, $before, $query] = $match;
                $position = preg_match('/(?::\d{1,7}){1,2}\z/', $query, $found) === 1 ? $found[0] : '';
                if (str_contains($query, '=')) {
                    return $before . ($position !== '' ? $position : self::TO_LINE_END);
                }
                $urlLike = str_contains($before, '/') || preg_match('/\.[A-Za-z]{2,}\z/', $before) === 1;

                return $urlLike ? $before . $position : $whole;
            },
            $value,
        );

        return self::replace('/ ?' . self::TO_LINE_END . '[^\n]*+/u', '', $value);
    }

    /** What Telegram says about a person, and pairs of personal names (see the class comment, rule 3) */
    private static function people(string $value): string
    {
        // initData's user (a JSON object with the id, names and username), percent-encoded or not, with or without
        // the rest of initData around it
        $value = self::replace('/(?<![A-Za-z0-9_])(user|tgWebAppData|init_?data)(=|%3D)[^&\s"\']*+/iu', '$1$2' . self::MASK, $value);

        // "first_name":"Aziz", \"name\":\"Aziz\", name: Aziz, address=Chilonzor 5: a quoted value to its closing quote
        // (or the end of the line), a bare one to the next , ; & } ] or line break
        return self::replace(
            '/(?<![A-Za-z0-9\\\\])(\\\\*+["\']?(?:' . self::PERSONAL_PAIR . ')\\\\*+["\']?\s*+[:=]\s*+)(?:\\\\*+(["\'])(?:(?!\2)[^\\\\\n]|\\\\.)*+\2?|[^,;&}\]\n]*+)/iu',
            '$1' . self::MASK,
            $value,
        );
    }

    /** The end of a scrubbed text whose input was cut: the last CUT_TAIL_BYTES go, back to a space */
    private static function dropTail(string $value): string
    {
        $keep = strlen($value) - self::CUT_TAIL_BYTES;
        if ($keep <= 0) {
            return '';
        }
        $value = self::cut($value, $keep);
        $space = strrpos($value, ' ');
        $line = strrpos($value, "\n");
        $at = max($space === false ? -1 : $space, $line === false ? -1 : $line);

        return rtrim($at >= $keep - 512 && $at >= 0 ? substr($value, 0, $at) : $value);
    }

    /** preg_replace that fails closed: an error (a backtrack limit) empties the text, never returns it unscrubbed */
    private static function replace(string $pattern, string $replacement, string $value): string
    {
        return (string) preg_replace($pattern, $replacement, $value);
    }

    /**
     * @param  callable(array<int|string, string>): string  $callback
     */
    private static function replaceCallback(string $pattern, callable $callback, string $value): string
    {
        return (string) preg_replace_callback($pattern, $callback, $value);
    }
}
