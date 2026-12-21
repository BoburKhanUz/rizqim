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
            'query string of a url' => ['GET https://api.rizqim.uz/api/v1/orders?phone=901234567&name=Aziz+Karimov failed', ['901234567', 'Aziz', 'Karimov', 'name=', 'failed'], ['api.rizqim.uz/api/v1/orders']],
            // (fix B, S3: a query with values goes to the end of its line: a value may hold spaces)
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

    /**
     * Fix B, B3 (two reviews): every way a phone number was still getting through.
     *
     * @return array<string, array{0: string}>
     */
    public static function phones(): array
    {
        return [
            'no-break spaces' => ["tel +998\u{00A0}90\u{00A0}123\u{00A0}45\u{00A0}67 band"],
            'narrow no-break spaces' => ["tel +998\u{202F}90\u{202F}123\u{202F}45\u{202F}67 band"],
            'thin and ideographic spaces' => ["tel 90\u{2009}123\u{3000}45\u{2007}67 band"],
            'dots, local' => ['tel 90.123.45.67 band'],
            'dots, international' => ['tel +998.90.123.45.67 band'],
            'slashes' => ['tel 998/90/123/45/67 band'],
            'grouped 3-2-2-2' => ['tel 901 23 45 67 band'],
            'brackets without a space' => ['tel (90)123-45-67 band'],
            'russian trunk prefix' => ['tel 8 916 123-45-67 band'],
            'seven digits, city number' => ['tel 123-45-67 band'],
            'percent-encoded spaces' => ['tel +998%2090%20123%2045%2067 band'],
            'double percent-encoded spaces' => ['tel +998%252090%2520123%252045%252067 band'],
            'full-width digits' => ["tel \u{FF0B}\u{FF19}\u{FF19}\u{FF18}\u{FF19}\u{FF10}\u{FF11}\u{FF12}\u{FF13}\u{FF14}\u{FF15}\u{FF16}\u{FF17} band"],
            'zero-width characters between the digits' => ["tel 90\u{200B}123\u{200B}45\u{200B}67 band"],
        ];
    }

    #[DataProvider('phones')]
    public function test_a_phone_number_in_any_spelling_is_removed(string $input): void
    {
        $clean = ClientErrorScrubber::text($input, 500);

        $this->assertSame(0, preg_match('/[\d\x{FF10}-\x{FF19}]/u', $clean), $clean);
        $this->assertStringStartsWith('tel ', $clean);
        $this->assertStringEndsWith(' band', $clean);
        $this->assertStringContainsString(self::MASK, $clean);
    }

    /**
     * Fix B, B4: a card number is masked whatever follows it and whether or not it passes the Luhn check.
     *
     * @return array<string, array{0: string}>
     */
    public static function cards(): array
    {
        return [
            'followed by its expiry' => ['karta 8600 1234 5678 9012 12/27 rad etildi'],
            'followed by an amount' => ['karta 4111-1111-1111-1111 100 rad etildi'],
            'no-break spaces' => ["karta 8600\u{00A0}1234\u{00A0}5678\u{00A0}9012 rad etildi"],
            'not a Luhn number' => ['karta 8600 1234 5678 9013 rad etildi'],
            'nineteen digits' => ['karta 6262 1234 5678 9012 345 rad etildi'],
        ];
    }

    #[DataProvider('cards')]
    public function test_a_card_number_is_removed_whatever_follows_it(string $input): void
    {
        $clean = ClientErrorScrubber::text($input, 500);

        $this->assertSame(0, preg_match('/\d/', $clean), $clean);
        $this->assertStringStartsWith('karta ', $clean);
        $this->assertStringEndsWith(' rad etildi', $clean);
    }

    /** Fix B, B5: a release is a version or a commit and a platform one of a list; nothing else is kept */
    public function test_release_and_platform_take_a_strict_shape_only(): void
    {
        foreach (['1.4.2', '1.4.2+57', '2.3.1-beta.2', 'web-1.4.2', 'v1.4', '3f2a1b9c0d4e', str_repeat('3f2a1b9c0d', 4)] as $ok) {
            $this->assertSame($ok, ClientErrorScrubber::release($ok), $ok);
        }
        $secret = str_repeat('Ab3x', 8);
        foreach ([
            '998 90 123 45 67', '90.123.45.67', '998901234567', '+998901234567', '901234567', '1234567', 'Alisher Valiyev', 'Alisher', $secret,
            str_repeat('a1b2', 8), '1.2.3 4111 1111 1111 1111', '1.4.2+998901234567', '1.4.2+901.23.45.67', 'aziz@mail.ru', 'v=1&phone=1', '', ' 1.4.2', "1.4.2\n", 5, null, ['1'],
        ] as $bad) {
            $this->assertNull(ClientErrorScrubber::release($bad), json_encode($bad));
        }

        foreach (['web' => 'web', 'android' => 'android', 'Android 14' => 'android 14', 'iOS 17.2' => 'ios 17.2', 'windows' => 'windows', 'linux' => 'linux', 'macos' => 'macos', 'sunmi' => 'sunmi', 'unknown' => 'unknown'] as $input => $kept) {
            $this->assertSame($kept, ClientErrorScrubber::platform($input), $input);
        }
        foreach (['998 90 123 45 67', 'Alisher Valiyev', $secret, 'android 998901234', 'web 1.2.3 4111 1111 1111 1111', 'Mozilla/5.0 (X11; Linux)', 'linux/x64', '', 5, null, ['web']] as $bad) {
            $this->assertNull(ClientErrorScrubber::platform($bad), json_encode($bad));
        }
    }

    /**
     * Fix B, S1: what Telegram tells the Mini App about a person.
     *
     * @return array<string, array{0: string, 1: list<string>, 2: list<string>}>
     */
    public static function people(): array
    {
        return [
            'initData user on its own' => ['open user=%7B%22id%22%3A1%2C%22first_name%22%3A%22Aziz%22%7D done', ['Aziz', 'first_name', '%7B'], ['open']],
            'initData user, encoded once more' => ['open user%3D%257B%2522id%2522%253A1%252C%2522first_name%2522%253A%2522Aziz%2522%257D done', ['Aziz', 'first_name'], ['open']],
            'initData user, encoded twice more' => ['open user%253D%25257B%252522first_name%252522%25253A%252522Aziz%252522%25257D done', ['Aziz', 'first_name'], ['open']],
            'a json object of a person' => ['payload {"first_name":"Aziz","last_name" : "Karimov","username":"azizk","name":"Aziz K","full_name":"Aziz Karimov","address":"Chilonzor 5, 12-uy","ok":true} rejected', ['Aziz', 'Karimov', 'azizk', 'Chilonzor', '12-uy'], ['payload', '"ok":true', 'rejected']],
            'a json object inside a json string' => ['body "{\"first_name\":\"Aziz\",\"last_name\":\"Karimov\"}" rejected', ['Aziz', 'Karimov'], ['rejected']],
            'names under other keys' => ['user {displayName: Aziz Karimov, delivery_address: Chilonzor 5, customer_phone: band, contactEmail: yoq} rejected', ['Aziz', 'Karimov', 'Chilonzor', 'band', 'yoq'], ['user', 'rejected']],
            'a telegram handle' => ['ping @aziz_karimov now', ['aziz_karimov'], ['ping', 'now']],
            't.me link' => ['see https://t.me/azizk_shop for more', ['azizk_shop'], ['see', 'for more']],
            't.me link without a scheme' => ['see t.me/azizk_shop', ['azizk_shop'], ['see']],
        ];
    }

    /**
     * @param  list<string>  $gone
     * @param  list<string>  $kept
     */
    #[DataProvider('people')]
    public function test_what_telegram_says_about_a_person_is_removed(string $input, array $gone, array $kept): void
    {
        $clean = ClientErrorScrubber::text($input, 2000);

        foreach ($gone as $secret) {
            $this->assertStringNotContainsString($secret, $clean, $clean);
        }
        foreach ($kept as $part) {
            $this->assertStringContainsString($part, $clean, $clean);
        }
    }

    public function test_a_firefox_frame_and_a_package_scope_are_not_read_as_telegram_handles(): void
    {
        $stack = "render@https://partner.rizqim.uz/_next/static/chunks/main.js:1:2\n@https://partner.rizqim.uz/_next/static/chunks/main.js:3:4\n    at x (webpack-internal:///./node_modules/@tanstack/query-core/build/index.js:5:6)";

        $this->assertSame($stack, ClientErrorScrubber::text($stack, 8192));
    }

    /**
     * Fix B, S3: a query string is removed after anything that looks like a URL, and when it carries values, to the
     * end of the line (a value may hold spaces).
     *
     * @return array<string, array{0: string, 1: list<string>, 2: list<string>}>
     */
    public static function queries(): array
    {
        return [
            'a relative url' => ['GET api/v1/customers?name=Ali Valiyev&addr=Chilonzor 12', ['Ali', 'Valiyev', 'Chilonzor', 'addr', '12'], ['GET api/v1/customers']],
            'a host without a scheme' => ['open rizqim.uz/orders?customer=Ali', ['Ali', 'customer'], ['open rizqim.uz/orders']],
            'a uri pair' => ['uri=orders/12?comment=Eshik kodi 45, 3-qavat', ['Eshik', 'kodi', '45', 'qavat', 'comment'], ['orders/']],
            'the next line stays' => ["GET /a/b?x=Ali Valiyev\nnext line", ['Ali', 'Valiyev'], ['GET /a/b', 'next line']],
            'a frame position after a query stays' => ['at f (https://x.uz/app.js?v=3f2a:10:20)', ['3f2a', 'v='], ['https://x.uz/app.js', ':10:20)']],
        ];
    }

    /**
     * @param  list<string>  $gone
     * @param  list<string>  $kept
     */
    #[DataProvider('queries')]
    public function test_a_query_string_is_removed_after_any_url(string $input, array $gone, array $kept): void
    {
        $clean = ClientErrorScrubber::text($input, 2000);

        foreach ($gone as $secret) {
            $this->assertStringNotContainsString($secret, $clean, $clean);
        }
        foreach ($kept as $part) {
            $this->assertStringContainsString($part, $clean, $clean);
        }
    }

    /** Fix B, S4: the cut that bounds the work never leaves half a secret behind */
    public function test_a_secret_cut_in_half_by_the_input_limit_is_not_left_behind(): void
    {
        $limit = 32768;
        $bearer = 'Bearer ' . str_repeat('abcde', 8);
        $clean = ClientErrorScrubber::text(str_repeat('word ', intdiv($limit - 15, 5)) . str_repeat('x', ($limit - 15) % 5) . ' ' . $bearer, 40000);
        $this->assertStringNotContainsString('abcde', $clean, substr($clean, -60));

        $phone = '+998 90 123 45 67';
        $clean = ClientErrorScrubber::text(str_repeat('word ', intdiv($limit - 12, 5)) . str_repeat('x', ($limit - 12) % 5) . ' ' . $phone, 40000);
        $this->assertSame(0, preg_match('/\d/', $clean), substr($clean, -60));

        // A type is scrubbed whole as well, not after a cut to 512 bytes
        $type = (string) ClientErrorScrubber::label(str_repeat('Xy ', 167) . $phone, 2000);
        $this->assertSame(0, preg_match('/\d/', $type), substr($type, -60));
    }

    /**
     * Fix B, S5: no input makes a field cost more than a few milliseconds. The target is 50 ms per field of 32 KB; the
     * bound here is wider so a busy CI runner does not fail it.
     *
     * @return array<string, array{0: string}>
     */
    public static function adversarial(): array
    {
        $n = 32768;

        return [
            'slashes' => [str_repeat('/', $n)],
            'slashes then a query' => [str_repeat('/', $n - 4) . '?a=1'],
            'question marks' => [str_repeat('?', $n)],
            'a long word then an at sign' => [str_repeat('a', $n - 1) . '@'],
            'dots and letters then an at sign' => [str_repeat('a.', intdiv($n, 2) - 1) . '@x'],
            'digits' => [str_repeat('7', $n)],
            'digit groups' => [str_repeat('1 ', intdiv($n, 2))],
            'digit groups with brackets' => [str_repeat('(1)', intdiv($n, 3))],
            'colons and digits' => [str_repeat(':1', intdiv($n, 2))],
            'percent twenties' => [str_repeat('%20', intdiv($n, 3))],
            'percent twenty-fives' => [str_repeat('%25', intdiv($n, 3))],
            'quotes' => [str_repeat('"name":"', intdiv($n, 8))],
            'at signs' => [str_repeat('@a', intdiv($n, 2))],
            'equals' => [str_repeat('user=', intdiv($n, 5))],
            'hex' => [str_repeat('a1', intdiv($n, 2))],
            'eyJ' => [str_repeat('eyJ.', intdiv($n, 4))],
            'frames' => [str_repeat("at f (https://x/y.js?a:1:2)\n", intdiv($n, 28))],
            'spaces' => [str_repeat(' ', $n - 1) . 'x'],
            'a code word then spaces' => ['sms' . str_repeat(' ', $n - 4) . 'x'],
            'a code word then line breaks' => ['kod' . str_repeat("\n ", intdiv($n, 2) - 2) . 'x'],
            'backslashes' => [str_repeat('\\', $n - 8) . '"name":"'],
            'an open name pair' => ['"name":"' . str_repeat('a\\', intdiv($n, 2) - 8)],
            'name pairs' => [str_repeat('name=', intdiv($n, 5))],
            'plus signs and brackets' => [str_repeat('+(', intdiv($n, 2))],
            'ligatures that grow under NFKC' => [str_repeat("\u{FDFA}", intdiv($n, 3))],
            'bearer words' => [str_repeat('Bearer ', intdiv($n, 7))],
            'nine nine eight' => [str_repeat('998 ', intdiv($n, 4))],
        ];
    }

    #[DataProvider('adversarial')]
    public function test_no_input_makes_the_scrubbing_slow(string $input): void
    {
        $cost = function (callable $work): float {
            $best = INF;
            for ($i = 0; $i < 3; $i++) {
                $start = hrtime(true);
                $work();
                $best = min($best, (hrtime(true) - $start) / 1e6);
            }

            return $best;
        };

        $this->assertLessThan(250.0, $cost(fn () => ClientErrorScrubber::text($input, 8192)), 'text()');
        $this->assertLessThan(250.0, $cost(fn () => ClientErrorScrubber::path($input)), 'path()');
        $this->assertLessThan(250.0, $cost(fn () => ClientErrorScrubber::label($input, 120)), 'label()');
        $this->assertLessThan(250.0, $cost(fn () => ClientErrorScrubber::frames($input)), 'frames()');
        $this->assertLessThan(250.0, $cost(fn () => ClientErrorScrubber::context(['screen' => $input, 'route' => $input])), 'context()');
    }

    /** Fix B, S6: a route keeps only the segments that are plainly part of the app */
    public function test_a_path_segment_that_may_name_a_person_becomes_a_token(): void
    {
        $this->assertSame('/users/:token/orders', ClientErrorScrubber::path('/users/ali.valiyev/orders'));
        $this->assertSame('/u/:enc/:token', ClientErrorScrubber::path('/u/Алишер/ali_valiyev_1990'));
        $this->assertSame('/reset/:token', ClientErrorScrubber::path('/reset/AbCdEfGhIjKlMnOpQrStUvW'));
        $this->assertSame('/orders', ClientErrorScrubber::path('//partner.rizqim.uz/orders'));
        $this->assertSame('/orders/:id', ClientErrorScrubber::path('//ali.valiyev@partner.rizqim.uz/orders/12?x=1'));
        $this->assertSame('/api/v1/orders/:id', ClientErrorScrubber::path('/api/v1/orders/15'));
        $this->assertSame('/t/:token', ClientErrorScrubber::path('/t/abc12def'));
        $this->assertSame('/t/:token', ClientErrorScrubber::path('/t/a-very-long-segment-name'));
        $this->assertSame('/orders/new', ClientErrorScrubber::path('/orders/new'));
    }

    /** Fix B, S2: the context is a list of known keys with plain values; everything else is dropped */
    public function test_context_keeps_only_the_known_keys_with_plain_values(): void
    {
        $context = ClientErrorScrubber::context([
            'screen' => 'orders',
            'route' => 'orders/[id]',
            'online' => false,
            'retry' => 3,
            'status_code' => 500,
            'order_id' => 15234,
            'branch_id' => '12',
            'memory_mb' => 512.5,
            'action' => 'call 901234567 or aziz@mail.ru',
            'endpoint' => 'https://partner.rizqim.uz/orders?phone=901234567',
            'component' => str_repeat('ab ', 100),
            // Not on the list, whatever they hold
            'note' => 'x',
            'customer_name' => 'Aziz Karimov',
            'name' => 'Aziz',
            'phone' => '+998901234567',
            'telegram_id' => 5123456789,
            'retries' => 3,
            'k1' => 'x',
            'Screen' => 'x',
            7 => 'x',
            // On the list, but not a plain value
            'locale' => ['uz' => 'Aziz'],
            'os' => null,
            'build' => ['a'],
            // A number that may be a phone or a Telegram id
            'count' => 901234567,
            'device_model' => 5123456789,
        ]);

        $this->assertSame([
            'screen' => 'orders',
            'route' => 'orders/[id]',
            'online' => false,
            'retry' => 3,
            'status_code' => 500,
            'order_id' => 15234,
            'branch_id' => 12,
            'memory_mb' => 512.5,
            'action' => 'call ' . self::MASK . ' or ' . self::MASK,
            'endpoint' => 'https://partner.rizqim.uz/orders',
            'component' => rtrim(str_repeat('ab ', 40)),
        ], $context);

        // An id is a number or nothing
        $this->assertNull(ClientErrorScrubber::context(['order_id' => 'Aziz', 'branch_id' => '12a', 'order_id ' => 1]));
        $this->assertNull(ClientErrorScrubber::context(['order_id' => 998901234567, 'branch_id' => -1]));
        $this->assertNull(ClientErrorScrubber::context(['nested' => ['screen' => 'x']]));
        $this->assertNull(ClientErrorScrubber::context([]));
        $this->assertNull(ClientErrorScrubber::context(['a', 'b']));
        $this->assertNull(ClientErrorScrubber::context('screen=orders'));
    }

    /** Fix B, B1: the size is the one PostgreSQL will measure (jsonb text), and a number is never written out long */
    public function test_context_is_measured_as_the_database_will_store_it_and_floats_stay_short(): void
    {
        $keys = ['screen', 'route', 'component', 'action', 'locale', 'app_version', 'build', 'status', 'method', 'endpoint', 'connection', 'device_model', 'os', 'os_version', 'orientation', 'offline_queue', 'paired', 'retry', 'count', 'online'];
        $context = ClientErrorScrubber::context(array_fill_keys($keys, str_repeat('so\'z ', 8) . 'ab'));

        $this->assertNotNull($context);
        $this->assertLessThanOrEqual(1024, ClientErrorScrubber::storedBytes($context));
        $this->assertGreaterThan(900, ClientErrorScrubber::storedBytes($context), 'as much as fits is kept');
        // jsonb writes ": " and ", ": two bytes per pair more than compact JSON
        $this->assertSame(strlen((string) json_encode($context)) + 2 * count($context) - 1, ClientErrorScrubber::storedBytes($context));

        $context = ClientErrorScrubber::context(['count' => 1e300, 'retry' => -1e300, 'memory_mb' => 1e15, 'status_code' => INF, 'online' => NAN, 'screen' => 'x', 'offline_queue' => 0.1 + 0.2, 'paired' => 1e-300]);
        $this->assertSame(['screen' => 'x', 'offline_queue' => 0.3, 'paired' => 0.0], $context);
    }
}
