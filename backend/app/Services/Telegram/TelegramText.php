<?php

namespace App\Services\Telegram;

use Stringable;

/**
 * The text of a Telegram message with bold, italic or links, and the only place that sets `parse_mode`. The words are a
 * constant template with `{name}` places; what goes into them (a customer's name, a comment, a dish) is made harmless
 * here, whatever a person typed: Telegram refuses the whole message for one unclosed `_` or `*`.
 *
 *   TelegramText::markdown("👤 *Mijoz:* {name}\n", ['name' => $order->user->name])->say("📝 {note}\n", ['note' => $order->notes])
 *
 * A template is never put together from values: TelegramTextGuardTest reads every call in app/ and fails on one that is.
 * Markdown is Telegram's legacy one (`*bold*`, `_italic_`, `` `code` ``, `[label](url)`): inside its marks a backslash
 * escapes nothing, so a mark in a bold value closes the bold, stands escaped, and opens it again.
 *
 * A message holds 4096 characters: a value is cut at VALUE_LIMIT, and pieces that no longer fit are left out ("…").
 */
final class TelegramText implements Stringable
{
    private const MARKDOWN = 'Markdown';

    private const HTML = 'HTML';

    /** Telegram's 4096 less some room, in the UTF-16 units it counts. */
    private const LIMIT = 4000;

    private const VALUE_LIMIT = 700;

    private string $text = '';

    private int $length = 0;

    private bool $full = false;

    private function __construct(private readonly string $mode) {}

    /** @param array<string, mixed> $values */
    public static function markdown(string $template = '', array $values = []): self
    {
        return (new self(self::MARKDOWN))->say($template, $values);
    }

    /** @param array<string, mixed> $values */
    public static function html(string $template = '', array $values = []): self
    {
        return (new self(self::HTML))->say($template, $values);
    }

    /**
     * Adds a piece: a constant template, its marks closed within it, and the values of its `{places}`.
     *
     * @param  array<string, mixed>  $values
     */
    public function say(string $template, array $values = []): self
    {
        $values = array_map(self::short(...), $values);
        $piece = $this->mode === self::HTML ? self::renderHtml($template, $values) : self::renderMarkdown($template, $values);

        return $this->append($piece, self::units(self::plain($piece, $this->mode)));
    }

    /** Adds another text of the same kind. */
    public function with(self $other): self
    {
        return $this->append($other->text, $other->length);
    }

    public function __toString(): string
    {
        return $this->text;
    }

    /**
     * The sendMessage options that go with the text.
     *
     * @param  array<string, mixed>  $more  reply_markup, link_preview_options…
     * @return array<string, mixed>
     */
    public function options(array $more = []): array
    {
        return ['parse_mode' => $this->mode] + $more;
    }

    /**
     * The Bot API parameters of a message whose marks Telegram refused, as plain text: the marks gone, all else (the
     * buttons) as it was. Null: there are no marks to take away.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null
     */
    public static function withoutMarks(array $params): ?array
    {
        $mode = $params['parse_mode'] ?? null;
        if (!is_string($mode) || $mode === '') {
            return null;
        }
        unset($params['parse_mode']);
        foreach (['text', 'caption'] as $field) {
            if (is_string($params[$field] ?? null)) {
                $params[$field] = self::plain($params[$field], $mode);
            }
        }

        return $params;
    }

    /** What the reader sees of a text; a mark that is never closed on its line is a character like any other. */
    private static function plain(string $text, string $mode): string
    {
        if ($mode === self::HTML) {
            return html_entity_decode((string) preg_replace('~</?(?:b|strong|i|em|u|s|a|code|pre)(?:\s[^<>]*)?>~i', '', $text), ENT_QUOTES | ENT_HTML5);
        }

        return preg_replace_callback(
            '~\\\\([_*`\[])|\[([^\]\n]*)\]\(([^)\n]*)\)|([_*`])([^\n]*?)\4~u',
            fn (array $m) => match (true) {
                $m[1] !== '' => $m[1],
                isset($m[5]) => $m[5],
                default => "{$m[2]} ({$m[3]})",
            },
            $text,
        ) ?? $text;
    }

    /** @param array<string, string> $values */
    private static function renderHtml(string $template, array $values): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', fn (array $m) => isset($values[$m[1]]) ? htmlspecialchars($values[$m[1]], ENT_COMPAT) : $m[0], $template);
    }

    /**
     * Reads the template as Telegram does, into runs of one style, and writes each run so that nothing in it can end it.
     *
     * @param  array<string, string>  $values
     */
    private static function renderMarkdown(string $template, array $values): string
    {
        $out = '';
        [$style, $run, $label] = ['', '', ''];
        $flush = function (string $next = '') use (&$out, &$style, &$run, &$label): void {
            $piece = match ($style) {
                '' => self::escape($run),
                '(' => '[' . str_replace(']', ')', $label) . '](' . str_replace([')', ' '], ['%29', '%20'], $run) . ')',
                default => self::marked($run, $style),
            };
            $out .= self::joiner($out, $piece) . $piece;
            [$style, $run] = [$next, ''];
        };
        foreach (preg_split('/(\{[a-z_]+\}|\\\\[_*`\[]|\]\(|[_*`\[)])/', $template, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if ($token[0] === '{' && isset($values[substr($token, 1, -1)])) {
                $run .= $values[substr($token, 1, -1)];
            } elseif ($style === '' && in_array($token, ['_', '*', '`', '['], true)) {
                $flush($token);
            } elseif ($style === '[' && $token === '](') {
                [$label, $run, $style] = [$run, '', '('];
            } elseif (($style === '(' && $token === ')') || ($style !== '' && $token === $style && $token !== '[')) {
                $flush();
            } else {
                $run .= $style === '' && strlen($token) === 2 && $token[0] === '\\' ? $token[1] : $token;
            }
        }
        if (!in_array($style, ['', '('], true)) {
            // A template that never closes its mark (the guard test refuses one): the words, without the mark
            $style = '';
        }
        $flush();

        return $out;
    }

    /** Free text outside any mark. */
    private static function escape(string $text): string
    {
        return str_replace(['_', '*', '`', '['], ['\\_', '\\*', '\\`', '\\['], $text);
    }

    /** `*2*\**2=4*`: the marks in a marked run stand outside it, escaped. */
    private static function marked(string $run, string $mark): string
    {
        $parts = preg_split('/(' . preg_quote($mark, '/') . '+)/', $run, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(fn (string $part) => $part[0] === $mark ? str_repeat('\\' . $mark, strlen($part)) : $mark . $part . $mark, $parts));
    }

    /** A backslash a person typed last would escape the mark that follows it: an invisible word joiner between them. */
    private static function joiner(string $before, string $after): string
    {
        return str_ends_with($before, '\\') && $after !== '' && str_contains('_*`[', $after[0]) ? "\u{2060}" : '';
    }

    private static function short(mixed $value): string
    {
        $value = (string) $value;

        return mb_strlen($value) > self::VALUE_LIMIT ? mb_substr($value, 0, self::VALUE_LIMIT) . '…' : $value;
    }

    private static function units(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    private function append(string $piece, int $length): self
    {
        if ($this->length + $length <= self::LIMIT) {
            $this->text .= ($this->mode === self::MARKDOWN ? self::joiner($this->text, $piece) : '') . $piece;
            $this->length += $length;
        } elseif (!$this->full) {
            $this->full = true;
            $this->text .= "…\n";
        }

        return $this;
    }
}
