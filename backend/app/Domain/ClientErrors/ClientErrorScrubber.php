<?php

namespace App\Domain\ClientErrors;

use App\Support\SentryScrubber;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.4): everything an app's error report says is cleaned here before it is
 * stored or grouped. An error message, a stack or a route is free text written by code we do not control at run time
 * (a thrown string may quote a form field), so the rules are broader than Sentry's:
 *
 * - SentryScrubber::scrubString first: Bearer/Basic values, Sanctum tokens, Telegram bot tokens and initData, one-time
 *   codes, `key=value` pairs of sensitive names, +998 and international phone numbers, card numbers;
 * - the query string and fragment of every URL and path (the Mini App's signed initData lives in a fragment), keeping
 *   a stack frame's `:line:column`;
 * - e-mail addresses, JWTs, long hex strings and long random-looking tokens;
 * - a local phone number written out (90 123 45 67) and any run of seven or more digits (a phone without its country
 *   code, a Telegram id, a card or account number), except a frame's `:line:column`.
 *
 * What it cannot know is a person's name or a street inside a sentence: the apps must not put them in an error
 * (docs/API.md "Ilova xatolari"), and the samples are read only by the RIZQIM team and dropped after two months.
 *
 * Static and pure: no I/O. Every result is cut to a byte limit on a character boundary after the scrubbing (a secret
 * is never cut in half by the limit and then missed).
 */
final class ClientErrorScrubber
{
    public const MASK = SentryScrubber::MASK;

    /** Input longer than this is cut before the regular expressions run (bounds the work per field) */
    private const MAX_INPUT_BYTES = 32768;

    /** Context keys whose value is personal whatever it holds (on top of SentryScrubber::isSensitiveKey) */
    private const PERSONAL_KEY_FRAGMENTS = [
        'email', 'address', 'telegram', 'username', 'fullname', 'firstname', 'lastname', 'customer', 'passport', 'birth', 'tgid', 'chatid',
    ];

    /** Stands for a mask that was already in the text while the rules run (text()) */
    private const HELD = "\u{E000}";

    private const CONTEXT_MAX_KEYS = 20;

    private const CONTEXT_MAX_BYTES = 1024;

    private const CONTEXT_VALUE_BYTES = 200;

    /** Free text (a message, a stack), scrubbed and cut to $maxBytes */
    public static function text(string $value, int $maxBytes): string
    {
        $value = self::clean($value);
        if ($value === '') {
            return '';
        }
        // A mask already in the text (scrubbed once before) is held aside, so no rule reads it as a value again.
        // The placeholder is a private-use character clean() has just removed from the input: it cannot be forged
        $value = str_replace(self::MASK, self::HELD, $value);

        // The query string and fragment of a URL or an absolute path; a frame's trailing :line:column is kept
        $value = (string) preg_replace(
            '~((?:https?|wss?|file|package|dart|webpack(?:-internal)?)://[^\s?#"\'<>()]+|(?<![\w.])/[^\s?#"\'<>()]*)[?#][^\s"\'<>()]*?((?::\d{1,7}){0,2})(?=[\s"\'<>()]|$)~i',
            '$1$2',
            $value,
        );

        $value = SentryScrubber::scrubString($value);

        // JSON Web Tokens (header.payload.signature, base64url)
        $value = (string) preg_replace('/\beyJ[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]{5,}(?:\.[A-Za-z0-9_-]*)?/', self::MASK, $value);
        // E-mail addresses
        $value = (string) preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/', self::MASK, $value);
        // Long hex strings (hashes, tokens, signatures) and long random-looking tokens that hold a digit
        $value = (string) preg_replace('/(?<![A-Za-z0-9])[A-Fa-f0-9]{32,}(?![A-Za-z0-9])/', self::MASK, $value);
        $value = (string) preg_replace('/(?<![A-Za-z0-9_\-])(?=[A-Za-z0-9_\-]*\d)(?=[A-Za-z0-9_\-]*[A-Za-z])[A-Za-z0-9_\-]{40,}(?![A-Za-z0-9_\-])/', self::MASK, $value);
        // A local phone number written out: 90 123 45 67, (90) 123-45-67
        $value = (string) preg_replace('/(?<![\w.])\(?\d{2}\)?[ \-]\d{3}[ \-]?\d{2}[ \-]?\d{2}(?![\w])/', self::MASK, $value);
        // Any run of seven or more digits, except a frame position (:line:column is matched first and kept)
        $value = (string) preg_replace_callback(
            '/(:\d{1,7}:\d{1,7}(?!\d))|(?<!\d)\d{7,}(?!\d)/',
            fn (array $match) => ($match[1] ?? '') !== '' ? $match[0] : self::MASK,
            $value,
        );

        return self::cut(str_replace(self::HELD, self::MASK, $value), $maxBytes);
    }

    /**
     * A short label (an error type, a release, a platform): scrubbed, one line, a plain character set only. Null when
     * nothing is left.
     */
    public static function label(mixed $value, int $maxBytes): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = self::text(self::cut($value, 512), 512);
        $value = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9_.$<>:\[\] \-]/', ' ', $value)));

        return $value === '' ? null : self::cut($value, $maxBytes);
    }

    /**
     * A release (1.4.2, 1.4.2+57, a git hash, web-2026.12.21) or a platform (android 14, web, windows): letters,
     * digits and . _ + - / and spaces, never a run of seven digits. Anything else is not kept.
     */
    public static function version(mixed $value, int $maxBytes = 32): ?string
    {
        if (!is_string($value) || strlen($value) > $maxBytes || preg_match('/^[A-Za-z0-9][A-Za-z0-9._+\/ \-]*$/', $value) !== 1) {
            return null;
        }
        // A git hash is hex and may hold a long run of digits; anything else with one is not a version
        if (preg_match('/\d{7,}/', $value) === 1 && preg_match('/^[0-9a-f]{7,40}$/', $value) !== 1) {
            return null;
        }
        if (preg_match('/^\d+$/', $value) === 1 && strlen($value) > 6) {
            return null;
        }

        return $value;
    }

    /**
     * Where the error happened, as a route: no scheme or host, no query string or fragment, every number `:id`, every
     * UUID `:uuid`, a long token (an invite or pairing link) `:token`, a percent-encoded segment `:enc`.
     */
    public static function path(mixed $value, int $maxBytes = 200): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = self::cut(self::clean($value), 2048);
        $value = (string) preg_replace('~^[a-z][a-z0-9+.\-]*://[^/?#]*~i', '', $value);
        $value = (string) preg_replace('/[?#].*$/s', '', $value);
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $segments = [];
        foreach (explode('/', $value) as $segment) {
            if ($segment === '') {
                $segments[] = '';
            } elseif (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $segment) === 1) {
                $segments[] = ':uuid';
            } elseif (str_contains($segment, '%') || preg_match('/[^\x20-\x7E]/', $segment) === 1) {
                $segments[] = ':enc';
            } elseif (strlen($segment) >= 24 || str_contains($segment, '@')) {
                $segments[] = ':token';
            } else {
                $segments[] = (string) preg_replace('/\d+/', ':id', $segment);
            }
        }
        $path = (string) preg_replace('/[^A-Za-z0-9_\-.\/:~]/', '', implode('/', $segments));

        return $path === '' ? null : self::cut($path, $maxBytes);
    }

    /**
     * The report's context as a flat map of at most 20 short scalars, scrubbed by key (SentryScrubber's sensitive
     * names, plus names that say the value is about a person) and by value; at most 1 KB as JSON (keys are dropped
     * from the end until it fits). Null when nothing is left.
     *
     * @return array<string, bool|float|int|string|null>|null
     */
    public static function context(mixed $context): ?array
    {
        if (!is_array($context) || $context === [] || array_is_list($context)) {
            return null;
        }

        $clean = [];
        foreach ($context as $key => $value) {
            if (count($clean) >= self::CONTEXT_MAX_KEYS) {
                break;
            }
            if (!is_string($key) || preg_match('/^[A-Za-z][A-Za-z0-9_.\-]{0,39}$/', $key) !== 1) {
                continue;
            }
            if (SentryScrubber::isSensitiveKey($key) || self::isPersonalKey($key)) {
                $clean[$key] = self::MASK;
            } elseif (is_bool($value) || $value === null) {
                $clean[$key] = $value;
            } elseif (is_int($value) || is_float($value)) {
                // A number is held to the same rule as text: seven or more digits may be a phone or a Telegram id
                $text = self::text((string) $value, 64);
                $clean[$key] = $text === (string) $value ? $value : $text;
            } elseif (is_string($value)) {
                $clean[$key] = self::text($value, self::CONTEXT_VALUE_BYTES);
            }
            // Nested values are not kept
        }

        while ($clean !== []) {
            $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            if ($encoded !== false && strlen($encoded) <= self::CONTEXT_MAX_BYTES) {
                return $clean;
            }
            array_pop($clean);
        }

        return null;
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
            $line = trim($line);
            // V8: "at fn (url:1:2)"; Firefox/Safari: "fn@url:1:2"; Dart: "#0 fn (package:app/x.dart:1:2)"
            if ($line === '' || preg_match('/^(?:at\s|#\d+\s)|@|^[\w$.<>]+\s*\(.*:\d+/', $line) !== 1) {
                continue;
            }
            $line = (string) preg_replace('/^#\d+\s+/', '', $line);
            $line = (string) preg_replace('~[a-z][a-z0-9+.\-]*://[^/\s)]*~i', '', $line);
            $line = (string) preg_replace('/(?::\d+)+(?=\)|$|\s)/', '', $line);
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

    /** Valid UTF-8 without control characters (line breaks and tabs stay), bounded */
    private static function clean(string $value): string
    {
        if (strlen($value) > self::MAX_INPUT_BYTES) {
            $value = substr($value, 0, self::MAX_INPUT_BYTES);
        }
        $value = mb_scrub($value, 'UTF-8');

        return trim((string) preg_replace('/[^\P{C}\n\t]/u', '', $value));
    }

    private static function isPersonalKey(string $key): bool
    {
        $normalised = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $key));
        if ($normalised === 'name') {
            return true;
        }
        foreach (self::PERSONAL_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalised, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
