<?php

namespace Tests\Unit;

use App\Domain\ClientErrors\ClientErrorScrubber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7): what an app's error report may still say after the server cleaned it.
 * Each personal or secret value below must be gone from the text, and the parts a developer needs (the error's words,
 * the file and the line) must still be there.
 */
class ClientErrorScrubberTest extends TestCase
{
    private const MASK = '[Filtered]';

    /**
     * @return array<string, array{0: string, 1: list<string>, 2: list<string>}>
     */
    public static function secrets(): array
    {
        // [input, what must be gone, what must stay]
        return [
            'uzbek phone, international form' => ['Mijoz +998901234567 topilmadi', ['998901234567', '901234567'], ['Mijoz', 'topilmadi']],
            'uzbek phone with spaces' => ['call +998 90 123-45-67 now', ['90 123', '45-67'], ['call', 'now']],
            'uzbek phone without plus' => ['user 998931112233 blocked', ['998931112233'], ['user', 'blocked']],
            'local phone, nine digits' => ['raqam 901234567 xato', ['901234567'], ['raqam', 'xato']],
            'local phone written out' => ['raqam 90 123 45 67 xato', ['123 45 67'], ['raqam', 'xato']],
            'local phone in brackets' => ['tel (93) 555-12-34 band', ['555-12-34', '555'], ['tel', 'band']],
            'foreign phone' => ['sms to +7 916 123 45 67 failed', ['916 123'], ['sms to', 'failed']],
            'phone as a json value' => ['{"phone":"+998901234567","ok":false}', ['998901234567'], ['"ok":false']],
            'telegram id' => ['telegram user 5123456789 not allowed', ['5123456789'], ['not allowed']],
            'bearer header' => ['Request failed: Authorization: Bearer 12|abcdefghijklmnopqrstuvwxyz0123456789ABCD', ['abcdefghijklmnopqrstuvwxyz0123456789ABCD', '12|abc'], ['Request failed']],
            'bearer value alone' => ['headers {Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl}', ['eyJhbGciOiJIUzI1NiJ9', 'c2lnbmF0dXJl'], ['headers']],
            'basic header' => ['Basic dXNlcjpwYXNzd29yZA== rejected', ['dXNlcjpwYXNzd29yZA'], ['rejected']],
            'sanctum token' => ['token was 57|Q2w8n3bV7xK1mZ4pL9sT6yR0uJ5hG2fD8aC3eW1q', ['Q2w8n3bV7xK1mZ4pL9sT6yR0uJ5hG2fD8aC3eW1q'], []],
            'jwt without a prefix' => ['got eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJV_adQssw5c back', ['eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9', 'SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJV_adQssw5c'], ['got', 'back']],
            'telegram bot token in a url' => ['fetch https://api.telegram.org/bot123456789:AAHsecretbottokenvalue_1234567890abcdef/sendMessage failed', ['AAHsecretbottokenvalue', '123456789:AAH'], ['api.telegram.org', 'failed']],
            'telegram initData as a query string' => ['init query_id=AAHdF6IQAAAAAN0XohDhrOrc&user=%7B%22id%22%3A279058397%2C%22first_name%22%3A%22Aziz%22%7D&auth_date=1662771648&hash=c501b71e775f74ce10e377dea85a7ea24ecd640b223ea86dfe453e0eaed2e2b2', ['AAHdF6IQAAAAAN0XohDhrOrc', '279058397', 'Aziz', 'c501b71e775f74ce'], ['init']],
            'telegram initData in a url fragment' => ['at https://app.rizqim.uz/#tgWebAppData=query_id%3DAAH%26user%3D%257B%2522id%2522%253A279058397%257D%26hash%3Dabc123&tgWebAppVersion=7.0', ['279058397', 'tgWebAppData', 'query_id'], ['app.rizqim.uz']],
            'initData key in json' => ['{"initData":"user=%7B%22id%22%3A1%7D&hash=deadbeef","x":1}', ['%7B%22id', 'deadbeef'], ['"x":1']],
            'email' => ['Account aziz.karimov+test@example.co.uz already exists', ['aziz.karimov', 'example.co.uz'], ['Account', 'already exists']],
            'email in a url path' => ['GET /api/v1/users/aziz@mail.ru/profile 404', ['aziz@mail.ru', 'mail.ru'], ['404']],
            'card number' => ['card 8600 1234 5678 9012 declined', ['8600 1234', '5678 9012'], ['declined']],
            'card number without spaces' => ['pan=4111111111111111', ['4111111111111111'], []],
            'one-time code' => ['kodingiz 482913 xato', ['482913'], ['xato']],
            'password pair' => ['login failed password=hunter2secret&remember=1', ['hunter2secret'], ['login failed']],
            'query string of a url' => ['GET https://api.rizqim.uz/api/v1/orders?phone=901234567&name=Aziz+Karimov failed', ['901234567', 'Aziz', 'Karimov', 'name='], ['api.rizqim.uz/api/v1/orders', 'failed']],
            'query string of a path' => ['at /orders/new?customer=Aziz%20Karimov&tel=935551234', ['Aziz', '935551234'], ['/orders/new']],
            'long hex secret' => ['signature 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08 mismatch', ['9f86d081884c7d65'], ['mismatch']],
            'long random token' => ['invite Zx8Kq2Lm9Nw4Pv7Rt1Yb6Cd3Fg5Hj0AsDfGhJkLqWe used', ['Zx8Kq2Lm9Nw4Pv7Rt1Yb6Cd3Fg5Hj0AsDfGhJkLqWe'], ['invite', 'used']],
            'api key pair' => ['config api_key=sk_live_abcdefghijklmnop1234 loaded', ['sk_live_abcdefghijklmnop1234'], ['loaded']],
            'inn or account number' => ['hisob 20208000900123456001 topilmadi', ['20208000900123456001'], ['topilmadi']],
        ];
    }

    /**
     * @param  list<string>  $gone
     * @param  list<string>  $kept
     */
    #[DataProvider('secrets')]
    public function test_personal_data_and_secrets_are_removed_from_free_text(string $input, array $gone, array $kept): void
    {
        $clean = ClientErrorScrubber::text($input, 8192);

        foreach ($gone as $secret) {
            $this->assertStringNotContainsString($secret, $clean, "still in: {$clean}");
        }
        foreach ($kept as $part) {
            $this->assertStringContainsString($part, $clean, "lost from: {$clean}");
        }
        $this->assertStringContainsString(self::MASK, $clean . (str_contains($input, '?') || str_contains($input, '#') ? self::MASK : ''));
        // Scrubbing what is already scrubbed changes nothing more
        $this->assertSame($clean, ClientErrorScrubber::text($clean, 8192));
    }

    public function test_a_stack_keeps_its_files_lines_and_columns(): void
    {
        $stack = "TypeError: Cannot read properties of undefined (reading 'total')\n"
            . "    at OrderCard (https://partner.rizqim.uz/_next/static/chunks/app/orders/page-3f2a1b9c0d4e5f6a.js?dpl=abc:1:1234567)\n"
            . "    at renderWithHooks (https://partner.rizqim.uz/_next/static/chunks/framework-0a1b2c3d.js:9:65432)\n"
            . "    at async fetchOrders (webpack-internal:///./src/lib/api/orders.ts:42:11)\n"
            . "#0      CartBloc.add (package:pos_cashier/cart/cart_bloc.dart:118:7)\n"
            . "loadOrders@https://admin.rizqim.uz/static/main.js:1:9876543";

        $clean = ClientErrorScrubber::text($stack, 8192);

        $this->assertStringContainsString("reading 'total'", $clean);
        $this->assertStringContainsString('page-3f2a1b9c0d4e5f6a.js:1:1234567)', $clean, 'the query string goes, the position stays (a 7-digit column of a minified bundle too)');
        $this->assertStringNotContainsString('dpl=abc', $clean);
        $this->assertStringContainsString('framework-0a1b2c3d.js:9:65432)', $clean);
        $this->assertStringContainsString('./src/lib/api/orders.ts:42:11', $clean);
        $this->assertStringContainsString('package:pos_cashier/cart/cart_bloc.dart:118:7', $clean);
        $this->assertStringContainsString('main.js:1:9876543', $clean);
        $this->assertStringNotContainsString(self::MASK, $clean, 'nothing in an ordinary stack is taken for a secret');
    }

    public function test_text_is_cut_to_its_limit_on_a_character_boundary_after_the_scrubbing(): void
    {
        $clean = ClientErrorScrubber::text(str_repeat('ў', 5000), 8192);
        $this->assertSame(8192, strlen($clean));
        $this->assertTrue(mb_check_encoding($clean, 'UTF-8'));

        // A phone straddling the limit is masked whole, never cut in half and left behind
        $clean = ClientErrorScrubber::text(str_repeat('a', 492) . ' +998901234567', 500);
        $this->assertStringNotContainsString('99890', $clean);
        $this->assertLessThanOrEqual(500, strlen($clean));

        $this->assertSame('', ClientErrorScrubber::text("\x00\x01\x02", 100));
        $this->assertSame('a?b', ClientErrorScrubber::text("a\xC3\x28b"[0] . "\xFF" . 'b', 100));
    }

    public function test_a_path_becomes_a_route_without_ids_query_or_host(): void
    {
        $this->assertSame('/orders/:id', ClientErrorScrubber::path('/orders/15234'));
        $this->assertSame('/orders/:id/items/:id', ClientErrorScrubber::path('https://partner.rizqim.uz/orders/15/items/3?tab=pay#top'));
        $this->assertSame('/customers/:id', ClientErrorScrubber::path('/customers/998901234567'));
        $this->assertSame('/customers/:id', ClientErrorScrubber::path('/customers/+998901234567'));
        $this->assertSame('/orders/:uuid/pay', ClientErrorScrubber::path('/orders/7d2f8a3c-1b4e-4c6a-9f0d-2e5b8c7a1f30/pay'));
        $this->assertSame('/invite/:token', ClientErrorScrubber::path('/invite/Zx8Kq2Lm9Nw4Pv7Rt1Yb6Cd3Fg5Hj0'));
        $this->assertSame('/users/:token', ClientErrorScrubber::path('/users/aziz@mail.ru'));
        $this->assertSame('/search/:enc', ClientErrorScrubber::path('/search/Aziz%20Karimov'));
        $this->assertSame('/search/:enc', ClientErrorScrubber::path('/search/Азиз'));
        $this->assertSame('/', ClientErrorScrubber::path('https://app.rizqim.uz/#tgWebAppData=user%3D1'));
        $this->assertSame('/login', ClientErrorScrubber::path('/login?phone=901234567'));
        $this->assertSame('OrdersScreen', ClientErrorScrubber::path('OrdersScreen'));
        $this->assertNull(ClientErrorScrubber::path('?phone=901234567'));
        $this->assertNull(ClientErrorScrubber::path(''));
        $this->assertNull(ClientErrorScrubber::path(['x']));
        $this->assertLessThanOrEqual(200, strlen((string) ClientErrorScrubber::path('/' . str_repeat('ab/', 200))));
    }

    public function test_release_and_platform_are_kept_only_in_a_plain_shape(): void
    {
        foreach (['1.4.2', '1.4.2+57', 'web-2026.12.21', '3f2a1b9c0d4e', 'android 14', 'windows', 'web', 'ios 17.2', 'linux/x64'] as $ok) {
            $this->assertSame($ok, ClientErrorScrubber::version($ok), $ok);
        }
        foreach (['+998901234567', '998901234567', '901234567', 'aziz@mail.ru', 'v=1&phone=1', str_repeat('1.', 20), '', 'Mozilla/5.0 (X11; Linux)', 5, null, ['1']] as $bad) {
            $this->assertNull(ClientErrorScrubber::version($bad), json_encode($bad));
        }
    }

    public function test_a_type_is_one_short_plain_line(): void
    {
        $this->assertSame('TypeError', ClientErrorScrubber::label('TypeError', 120));
        $this->assertSame('DioException [bad response]', ClientErrorScrubber::label("DioException [bad response]\n", 120));
        $this->assertSame('_TypeError', ClientErrorScrubber::label('_TypeError', 120));
        $this->assertStringNotContainsString('901234567', (string) ClientErrorScrubber::label('Error 901234567', 120));
        $this->assertStringNotContainsString('@', (string) ClientErrorScrubber::label('aziz@mail.ru', 120));
        $this->assertNull(ClientErrorScrubber::label('', 120));
        $this->assertNull(ClientErrorScrubber::label(['TypeError'], 120));
        $this->assertSame(120, strlen((string) ClientErrorScrubber::label(str_repeat('Xy', 150), 120)));
    }

    public function test_context_is_a_small_flat_map_scrubbed_by_key_and_by_value(): void
    {
        $context = ClientErrorScrubber::context([
            'screen' => 'orders',
            'online' => false,
            'retries' => 3,
            'order_id' => 15234,
            'telegram_id' => 5123456789,
            'chat' => 5123456789,
            'phone' => '+998901234567',
            'customer_name' => 'Aziz Karimov',
            'name' => 'Aziz',
            'email' => 'aziz@mail.ru',
            'delivery_address' => 'Chilonzor 5',
            'token' => 'abc',
            'note' => 'call 901234567 or aziz@mail.ru',
            'url' => 'https://partner.rizqim.uz/orders?phone=901234567',
            'nested' => ['phone' => '+998901234567'],
            'bad key!' => 'x',
            7 => 'x',
        ]);

        $this->assertSame('orders', $context['screen']);
        $this->assertFalse($context['online']);
        $this->assertSame(3, $context['retries']);
        $this->assertSame(15234, $context['order_id']);
        foreach (['telegram_id', 'chat', 'phone', 'customer_name', 'name', 'email', 'delivery_address', 'token'] as $key) {
            $this->assertSame(self::MASK, $context[$key], $key);
        }
        $this->assertSame('call ' . self::MASK . ' or ' . self::MASK, $context['note']);
        $this->assertSame('https://partner.rizqim.uz/orders', $context['url']);
        $this->assertArrayNotHasKey('nested', $context);
        $this->assertArrayNotHasKey('bad key!', $context);
        $this->assertArrayNotHasKey(7, $context);

        $encoded = json_encode($context);
        foreach (['901234567', '5123456789', 'Aziz', 'mail.ru', 'Chilonzor'] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }

    public function test_context_is_capped_at_twenty_keys_and_one_kilobyte(): void
    {
        $many = [];
        for ($i = 0; $i < 40; $i++) {
            $many['k' . $i] = str_repeat('x', 300);
        }
        $context = ClientErrorScrubber::context($many);

        $this->assertNotNull($context);
        $this->assertLessThanOrEqual(1024, strlen((string) json_encode($context)));
        $this->assertLessThanOrEqual(20, count($context));
        $this->assertSame(200, strlen($context['k0']));

        $this->assertNull(ClientErrorScrubber::context([]));
        $this->assertNull(ClientErrorScrubber::context(['a', 'b']));
        $this->assertNull(ClientErrorScrubber::context('screen=orders'));
        $this->assertNull(ClientErrorScrubber::context(['nested' => ['a' => 1]]));
    }

    public function test_the_fingerprint_ignores_hosts_positions_build_hashes_and_numbers(): void
    {
        $one = "TypeError: x is undefined\n    at OrderCard (https://partner.rizqim.uz/_next/static/chunks/page-3f2a1b9c0d4e5f6a.js:1:1234)\n    at render (https://partner.rizqim.uz/_next/static/chunks/framework-0a1b2c3d.js:9:65432)";
        $other = "TypeError: y is undefined\n    at OrderCard (https://staging.rizqim.uz/_next/static/chunks/page-aaaabbbbccccdddd.js:1:99)\n    at render (https://staging.rizqim.uz/_next/static/chunks/framework-11112222.js:12:7)";
        $different = "TypeError: x is undefined\n    at MenuCard (https://partner.rizqim.uz/_next/static/chunks/page-3f2a1b9c0d4e5f6a.js:1:1234)";

        $print = fn (string $stack, string $type = 'TypeError', string $app = 'partner_web', string $message = 'x') => ClientErrorScrubber::fingerprint($app, $type, ClientErrorScrubber::text($stack, 8192), $message);

        $this->assertSame($print($one), $print($other), 'another host, build and position is the same error');
        $this->assertNotSame($print($one), $print($different));
        $this->assertNotSame($print($one), $print($one, 'RangeError'));
        $this->assertNotSame($print($one), $print($one, 'TypeError', 'platform_admin'));
        $this->assertSame(40, strlen($print($one)));

        // Only the first five frames count
        $frames = fn (int $n) => implode("\n", array_map(fn (int $i) => "    at fn{$i}x (app.js:{$i}:1)", range(1, $n)));
        $this->assertCount(5, ClientErrorScrubber::frames($frames(9)));

        // Without a stack: the message, numbers and quoted values blanked
        $this->assertSame($print('', 'Error', 'pos_cashier', 'Order 15 not found in "Zal 1"'), $print('', 'Error', 'pos_cashier', 'Order 2731 not found in "Zal 2"'));
        $this->assertNotSame($print('', 'Error', 'pos_cashier', 'Order 15 not found'), $print('', 'Error', 'pos_cashier', 'Printer 15 not found'));

        // Dart frames
        $dart = "#0      CartBloc.add (package:pos_cashier/cart/cart_bloc.dart:118:7)\n#1      main (package:pos_cashier/main.dart:10:5)";
        $this->assertSame(['CartBloc.add (package:pos_cashier/cart/cart_bloc.dart)', 'main (package:pos_cashier/main.dart)'], ClientErrorScrubber::frames($dart));
    }
}
