<?php

namespace Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * Phase 8, H0-S0: the frozen contract of the partner app as tests read it: the fixtures of
 * packages/api-spec/fixtures/partner/ (README.md there), held to the rule of CourierContract::difference.
 *
 * H0-S1: assert every answer you build with assertMatches('alerts.list', $response->json()), one call per fixture your
 * route can produce, and the status with fixture(...)['status'].
 */
final class PartnerContract
{
    /** What a reason of a day story has besides its money, by `kind`; every other fact is null */
    private const REASON_FACTS = [
        'branch_closed' => ['name'], 'branch_opened' => ['name'],
        'sold_at_loss' => ['name', 'quantity', 'base_quantity', 'unit', 'price'],
        'sold_out' => ['name', 'at', 'base_quantity', 'unit'], 'taken_off' => ['name', 'at', 'base_quantity', 'unit'], 'not_on_sale' => ['name', 'base_quantity', 'unit'],
        'dish_quantity' => ['name', 'quantity', 'base_quantity', 'unit'],
        'channel_orders' => ['channel', 'count', 'base_count'], 'average_bill' => ['channel', 'count', 'price', 'base_price'],
        'additions' => ['price', 'base_price'], 'discount' => ['price', 'base_price'],
        'menu_price' => ['name', 'quantity', 'unit', 'price', 'base_price'], 'ingredient_price' => ['name', 'quantity', 'unit', 'price', 'base_price'],
        'dish_cost' => [],
    ];

    /** Facts that a kind has in some stores only: a store where one branch sells names none */
    private const REASON_MAY_HAVE = ['sold_at_loss' => ['branch', 'channel'], 'sold_out' => ['branch'], 'taken_off' => ['branch'], 'not_on_sale' => ['branch']];

    public static function dir(): string
    {
        return dirname(base_path()) . '/packages/api-spec/fixtures/partner';
    }

    /**
     * @return list<string> fixture names (file names without .json), sorted
     */
    public static function names(string $prefix = ''): array
    {
        $names = array_map(fn (string $path) => basename($path, '.json'), glob(self::dir() . '/*.json') ?: []);
        sort($names);

        return array_values(array_filter($names, fn (string $name) => $prefix === '' || str_starts_with($name, $prefix)));
    }

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $name): array
    {
        $path = self::dir() . "/{$name}.json";
        Assert::assertFileExists($path, "No partner fixture [{$name}]");

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The `response` of an API fixture (the whole envelope).
     *
     * @return array<string, mixed>
     */
    public static function response(string $name): array
    {
        return self::fixture($name)['response'];
    }

    /**
     * $actual (a decoded JSON answer, the envelope included) has the shape of the fixture's response.
     */
    public static function assertMatches(string $name, mixed $actual): void
    {
        $problem = CourierContract::difference(self::response($name), $actual, '$');
        Assert::assertNull($problem, "The answer does not have the shape of fixture [{$name}]: {$problem}");
    }

    /**
     * Each reason has the facts of its kind, as the app reads them (DayStoryReason.tryParse). assertMatches() cannot tell:
     * it holds every row to the first one of the fixture, and a null to anything.
     *
     * @param  list<array<string, mixed>>  $reasons
     */
    public static function assertReasons(array $reasons): void
    {
        $money = fn (mixed $value) => is_string($value) && preg_match('/^-?\d+\.\d{2}$/', $value) === 1;
        $quantity = fn (mixed $value) => is_string($value) && preg_match('/^\d+(\.\d+)?$/', $value) === 1;
        $text = fn (mixed $value) => is_string($value) && $value !== '';
        $facts = [
            'name' => $text, 'branch' => $text, 'channel' => fn (mixed $value) => in_array($value, ['hall', 'takeaway', 'aggregator', 'online'], true),
            'at' => fn (mixed $value) => is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1,
            'quantity' => $quantity, 'base_quantity' => $quantity, 'unit' => fn (mixed $value) => in_array($value, ['piece', 'kg', 'l'], true),
            'count' => is_int(...), 'base_count' => is_int(...), 'price' => $money, 'base_price' => $money,
        ];
        foreach ($reasons as $reason) {
            $kind = $reason['kind'];
            Assert::assertArrayHasKey($kind, self::REASON_FACTS, 'A kind of reason the partner app does not know');
            Assert::assertSame(['kind', 'amount', ...array_keys($facts)], array_keys($reason), $kind);
            Assert::assertTrue($money($reason['amount']), "{$kind}: amount");
            foreach ($facts as $fact => $fits) {
                $value = $reason[$fact];
                $expected = in_array($fact, self::REASON_FACTS[$kind], true) ? $fits($value)
                    : $value === null || (in_array($fact, self::REASON_MAY_HAVE[$kind] ?? [], true) && $fits($value));
                Assert::assertTrue($expected, "{$kind}: {$fact} is " . json_encode($value));
            }
        }
    }
}
