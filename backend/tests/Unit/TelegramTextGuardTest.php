<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramText;
use PHPUnit\Framework\TestCase;
use Tests\Support\TelegramMarkup;

/**
 * L road 1, finding 1: a message with marks is made by TelegramText alone, from a constant template and values. A new one
 * that puts a value into the template, or sets `parse_mode` itself, fails here.
 */
class TelegramTextGuardTest extends TestCase
{
    private const HOSTILE = ['ali_07', '*domofon', '[x', 'x](y', '`', 'oxiri\\', "a\n*_`[", '<b>&'];

    /** Where the literal may stand: the class itself. A `=> null` (plain text, said aloud) is let through anywhere. */
    private const OWNERS = ['app/Services/Telegram/TelegramText.php'];

    public function test_every_message_with_marks_is_a_constant_template_with_values(): void
    {
        $found = [];
        foreach ($this->sources() as $file => $code) {
            foreach ($this->faults($code) as $fault) {
                $found[] = "{$file}: {$fault}";
            }
        }
        $this->assertSame([], $found, "Give the value as `{place}` and in the array of TelegramText::markdown()/html()/say():\n" . implode("\n", $found));
    }

    /** Every template of the backend, each of its places filled with what breaks a raw one. */
    public function test_no_typed_value_breaks_any_template(): void
    {
        $count = 0;
        foreach ($this->sources() as $file => $code) {
            foreach ($this->calls($code) as [$kind, $template]) {
                if ($template === null) {
                    continue;
                }
                $count++;
                preg_match_all('/\{([a-z_]+)\}/', $template, $places);
                foreach ($kind === 'say' ? $this->kindsOf($code) : [$kind] as $mode) {
                    foreach (self::HOSTILE as $value) {
                        $text = TelegramText::$mode($template, array_fill_keys($places[1], $value));
                        $seen = str_replace("\u{2060}", '', TelegramMarkup::read($text->options(['text' => (string) $text])));
                        $this->assertStringNotContainsString('{', $seen, "{$file}: {$template}");
                        // A link's address is not read, only opened
                        if ($places[1] !== [] && !str_contains($template, ']({')) {
                            $this->assertStringContainsString($value, $seen, "{$file}: {$template}");
                        }
                    }
                }
            }
        }
        $this->assertGreaterThan(40, $count, 'the scan found no templates');
    }

    public function test_the_guard_sees_a_raw_value(): void
    {
        $bad = [
            '$t = TelegramText::markdown("👤 {$user->name}");',
            '$t = TelegramText::markdown("👤 " . $user->name, []);',
            '$t = TelegramText::html($text);',
            '$text->say("📝 $note\n");',
            '$text->say(sprintf("%s", $note));',
            '$telegram->sendMessage($id, "*{$name}*", ["parse_mode" => "Markdown"]);',
            '$telegram->sendMessage($id, "x", [\'parse_mode\' => $mode]);',
            '$telegram->sendMessage($id, $text . $note, $text->options());',
            '$telegram->sendMessage($id, (string) $text . $note, $text->options([]));',
        ];
        foreach ($bad as $code) {
            $this->assertNotSame([], $this->faults("<?php\n{$code}"), $code);
        }
        $good = [
            '$text = TelegramText::markdown("👤 {name}" . \'\n\', ["name" => $user->name])->say("ok"); $telegram->sendMessage($id, (string) $text, $text->options());',
            '$telegram->sendMessage($id, $anything, ["parse_mode" => null]);',
        ];
        foreach ($good as $code) {
            $this->assertSame([], $this->faults("<?php\n{$code}"), $code);
        }
    }

    /** @return list<string> */
    private function faults(string $code): array
    {
        $faults = [];
        foreach ($this->calls($code) as [$kind, $template, $line]) {
            if ($template === null) {
                $faults[] = "line {$line}: the template of {$kind}() is not a constant string";
            }
        }
        $tokens = $this->tokens($code);
        foreach ($tokens as $i => $token) {
            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && str_contains($token->text, 'parse_mode')
                && !(($tokens[$i + 1]->id ?? null) === T_DOUBLE_ARROW && strtolower($tokens[$i + 2]->text ?? '') === 'null')) {
                $faults[] = "line {$token->line}: parse_mode is set by hand (TelegramText::options() does)";
            }
        }
        // The options go with their own text, whole: nothing is joined to it on the way out
        preg_match_all('/(\$(?!this\b)\w+(?:\[\'\w+\'\])?)->options\(/', $code, $sent, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($sent as $match) {
            $near = substr($code, max(0, $match[0][1] - 200), 500);
            if (preg_match('/\(string\) ' . preg_quote($match[1][0], '/') . '\s*[,\])]/', $near) !== 1) {
                $faults[] = "{$match[1][0]}->options() is not sent with (string) {$match[1][0]} alone";
            }
        }

        return $faults;
    }

    /** @return list<array{'markdown'|'html'|'say', string|null, int}> each call's template; null: not a constant */
    private function calls(string $code): array
    {
        $tokens = $this->tokens($code);
        $calls = [];
        foreach ($tokens as $i => $token) {
            $made = $token->text === 'TelegramText' && ($tokens[$i + 1]->text ?? '') === '::' && in_array($tokens[$i + 2]->text ?? '', ['markdown', 'html'], true);
            $added = $token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]) && ($tokens[$i + 1]->text ?? '') === 'say';
            $at = $i + ($made ? 3 : 2);
            if ((!$made && !$added) || ($tokens[$at]->text ?? '') !== '(') {
                continue;
            }
            $template = '';
            for ($at++; !in_array($tokens[$at]->text ?? ')', [',', ')'], true); $at++) {
                $piece = $tokens[$at];
                $template = $template === null || !($piece->is(T_CONSTANT_ENCAPSED_STRING) || $piece->text === '.') ? null
                    : $template . ($piece->text === '.' ? '' : eval("return {$piece->text};"));
            }
            $calls[] = [$tokens[$i + ($made ? 2 : 1)]->text, $template, $token->line];
        }

        return $calls;
    }

    /** @return list<string> the kinds a file's ->say() may add to */
    private function kindsOf(string $code): array
    {
        return array_values(array_unique(array_filter(array_column($this->calls($code), 0), fn (string $kind) => $kind !== 'say'))) ?: ['markdown'];
    }

    /** @return list<\PhpToken> */
    private function tokens(string $code): array
    {
        return array_values(array_filter(\PhpToken::tokenize($code), fn (\PhpToken $token) => !$token->isIgnorable()));
    }

    /** @return iterable<string, string> */
    private function sources(): iterable
    {
        $root = dirname(__DIR__, 2);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/app", \FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() === 'php' && !in_array($name, self::OWNERS, true)) {
                yield $name => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
