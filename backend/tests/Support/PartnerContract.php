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
}
