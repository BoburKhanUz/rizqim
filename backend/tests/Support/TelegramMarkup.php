<?php

namespace Tests\Support;

/**
 * Reads a message's marks as the Bot API does (td's parse_markdown for the legacy mode, and its HTML mode), so a test
 * can say what Telegram would: refused ("can't parse entities"), or what the reader sees.
 */
final class TelegramMarkup
{
    /** @param array<string, mixed> $params of sendMessage; the text the reader sees. @throws \RuntimeException refused */
    public static function read(array $params): string
    {
        $text = (string) ($params['text'] ?? $params['caption'] ?? '');

        return match ($params['parse_mode'] ?? null) {
            'Markdown' => self::markdown($text),
            'HTML' => self::html($text),
            default => $text,
        };
    }

    public static function markdown(string $text): string
    {
        $out = '';
        for ($i = 0, $size = strlen($text); $i < $size; $i++) {
            $c = $text[$i];
            if ($c === '\\' && $i + 1 < $size && str_contains('_*`[', $text[$i + 1])) {
                $out .= $text[++$i];
                continue;
            }
            if (!str_contains('_*`[', $c)) {
                $out .= $c;
                continue;
            }
            $end = strpos($text, $c === '[' ? ']' : $c, $i + 1);
            if ($end === false) {
                throw new \RuntimeException("Bad Request: can't parse entities: Can't find end of the entity starting at byte offset {$i} in: {$text}");
            }
            $out .= substr($text, $i + 1, $end - $i - 1);
            $i = $end;
            if ($c === '[' && ($text[$end + 1] ?? '') === '(') {
                $i = strpos($text, ')', $end) ?: $size;
            }
        }

        return $out;
    }

    public static function html(string $text): string
    {
        $open = [];
        $out = preg_replace_callback('~<(/?)([a-z]+)>|<~', function (array $m) use (&$open, $text) {
            if (!isset($m[2]) || !in_array($m[2], ['b', 'i', 'u', 's', 'code', 'pre'], true) || ($m[1] !== '' && array_pop($open) !== $m[2])) {
                throw new \RuntimeException("Bad Request: can't parse entities in: {$text}");
            }
            if ($m[1] === '') {
                $open[] = $m[2];
            }

            return '';
        }, $text);
        if ($open !== []) {
            throw new \RuntimeException("Bad Request: can't parse entities: Can't find end tag in: {$text}");
        }

        return html_entity_decode((string) $out, ENT_QUOTES | ENT_HTML5);
    }
}
