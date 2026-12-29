<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TelegramMarkup;

/** L road 1, finding 1: whatever a person typed, the message is one Telegram accepts and says exactly that. */
class TelegramTextTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function typed(): array
    {
        $values = ['ali_07', '*domofon', '[eshik', 'x](y', '`', '**', '_*`[', 'a*b*c', 'oxiri\\', '\\', '\\*', "ikki\nqator *_", '<b>Osh</b>', 'A & B < C', '{note}', '```', ''];

        return array_combine(array_map(fn (string $value) => json_encode($value) ?: '', $values), array_map(fn (string $value) => [$value], $values));
    }

    #[DataProvider('typed')]
    public function test_a_typed_value_is_read_as_it_was_typed(string $value): void
    {
        $markdown = TelegramText::markdown("👤 *{name}* {name}_{name}_*{name}*\n", ['name' => $value])->say("{name}")->say("*{name}*", ['name' => $value]);
        $this->assertSame("👤 {$value} {$value}{$value}{$value}\n{name}{$value}", $this->seen(TelegramMarkup::markdown((string) $markdown)));

        $html = TelegramText::html("👤 <b>{name}</b> {name}\n", ['name' => $value])->say('{note}', ['note' => $value]);
        $this->assertSame("👤 {$value} {$value}\n{$value}", TelegramMarkup::html((string) $html));
    }

    #[DataProvider('typed')]
    public function test_the_plain_copy_says_the_same_without_the_marks(string $value): void
    {
        $keyboard = '{"inline_keyboard":[]}';
        foreach ([TelegramText::markdown("🆕 *Yangi #{code}*\n👤 {name}\n📝 *Izoh:* {name}", ['code' => 'A1', 'name' => $value]),
            TelegramText::html("🆕 <b>Yangi #{code}</b>\n👤 {name}\n📝 <b>Izoh:</b> {name}", ['code' => 'A1', 'name' => $value])] as $text) {
            $plain = TelegramText::withoutMarks($text->options(['text' => (string) $text, 'reply_markup' => $keyboard]));
            $this->assertSame(['reply_markup' => $keyboard, 'text' => "🆕 Yangi #A1\n👤 {$value}\n📝 Izoh: {$value}"], ['reply_markup' => $plain['reply_markup'] ?? null, 'text' => $this->seen($plain['text'] ?? '')]);
            $this->assertArrayNotHasKey('parse_mode', $plain ?? []);
        }
    }

    public function test_a_message_without_marks_has_no_plain_copy(): void
    {
        $this->assertNull(TelegramText::withoutMarks(['text' => 'ali_07 *']));
        $this->assertNull(TelegramText::withoutMarks(['text' => 'ali_07 *', 'parse_mode' => null]));
    }

    /** A message queued by the server before this one holds a raw value: its plain copy loses the marks it can tell. */
    public function test_the_plain_copy_of_a_broken_message_keeps_every_word(): void
    {
        $this->assertSame("🆕 Yangi\n👤 ali_07\n📝 *domofon", TelegramText::withoutMarks(['text' => "🆕 *Yangi*\n👤 ali_07\n📝 *domofon", 'parse_mode' => 'Markdown'])['text'] ?? null);
    }

    public function test_a_link_survives_its_label_and_address(): void
    {
        $text = (string) TelegramText::markdown('Siz [Shartlar]({url})ga rozisiz.', ['url' => 'https://rizqim.uz/a b(1)']);
        $this->assertSame('Siz [Shartlar](https://rizqim.uz/a%20b(1%29)ga rozisiz.', $text);
        $this->assertSame('Siz Shartlarga rozisiz.', TelegramMarkup::markdown($text));
    }

    public function test_a_message_stays_within_what_telegram_takes(): void
    {
        $text = TelegramText::markdown("*Yangi*\n");
        for ($i = 0; $i < 300; $i++) {
            $text->say("🍔 {line}\n", ['line' => "2x Osh_{$i} *katta*"]);
        }
        $text->say('*{address}*', ['address' => str_repeat('uzun_manzil*', 900)]);
        $seen = TelegramMarkup::markdown((string) $text);
        $this->assertLessThanOrEqual(4096, strlen(mb_convert_encoding($seen, 'UTF-16LE', 'UTF-8')) / 2);
        $this->assertStringContainsString("Osh_0 *katta*", $seen);
        $this->assertStringEndsWith("…\n", $seen);
    }

    /** The word joiner that keeps a typed backslash from escaping a mark is not to be seen. */
    private function seen(string $text): string
    {
        return str_replace("\u{2060}", '', $text);
    }
}
