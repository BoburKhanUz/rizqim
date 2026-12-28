<?php

namespace Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * Phase 7, K1-S0: the frozen contract of the courier app as tests read it: the fixtures of
 * packages/api-spec/fixtures/courier/ (README.md there) and the one rule every answer is held to.
 *
 * The rule (sameShape): two JSON values have the same shape when, recursively, objects have exactly the same keys,
 * lists hold elements of the first element's shape (an empty list matches any list), and scalars have the same JSON
 * type. `null` matches anything: a nullable field is always PRESENT, so its key is still compared. An int where the
 * fixture has a float is the same number type (41 and 41.2756 are both a latitude).
 *
 * K1-S1 and K1-S2: assert every answer you build with assertMatches('courier.me', $response->json()), one call per
 * fixture your route can produce, and the status with fixture(...)['status'].
 */
final class CourierContract
{
    public static function dir(): string
    {
        return dirname(base_path()) . '/packages/api-spec/fixtures/courier';
    }

    /**
     * @return list<string> fixture names (file names without .json), sorted
     */
    public static function names(): array
    {
        $names = array_map(fn (string $path) => basename($path, '.json'), glob(self::dir() . '/*.json') ?: []);
        sort($names);

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $name): array
    {
        $path = self::dir() . "/{$name}.json";
        Assert::assertFileExists($path, "No courier fixture [{$name}]");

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
        $problem = self::difference(self::response($name), $actual, '$');
        Assert::assertNull($problem, "The answer does not have the shape of fixture [{$name}]: {$problem}");
    }

    /**
     * Null when $actual has the shape of $expected, else the first difference with its path.
     */
    public static function difference(mixed $expected, mixed $actual, string $path = '$'): ?string
    {
        if ($expected === null || $actual === null) {
            return null;
        }
        $kind = self::kind($expected);
        // An empty PHP array is an empty list and an empty object alike: it matches any list, and an object only
        // when that is empty too
        if ($expected === [] || $actual === []) {
            $other = $expected === [] ? $actual : $expected;
            if (!is_array($other)) {
                return "{$path}: expected {$kind}, got " . self::kind($actual);
            }
            if ($other !== [] && !array_is_list($other)) {
                return "{$path}: " . ($expected === [] ? 'unexpected' : 'missing') . ' keys ' . implode(', ', array_keys($other));
            }

            return null;
        }
        if ($kind !== self::kind($actual)) {
            return "{$path}: expected {$kind}, got " . self::kind($actual);
        }
        if ($kind === 'object') {
            $missing = array_diff(array_keys($expected), array_keys($actual));
            $extra = array_diff(array_keys($actual), array_keys($expected));
            if ($missing !== [] || $extra !== []) {
                return "{$path}: " . trim(($missing !== [] ? 'missing keys ' . implode(', ', $missing) . ' ' : '') . ($extra !== [] ? 'unexpected keys ' . implode(', ', $extra) : ''));
            }
            foreach ($expected as $key => $value) {
                if (($problem = self::difference($value, $actual[$key], "{$path}.{$key}")) !== null) {
                    return $problem;
                }
            }
        }
        if ($kind === 'list' && $expected !== []) {
            foreach ($actual as $index => $value) {
                if (($problem = self::difference($expected[0], $value, "{$path}[{$index}]")) !== null) {
                    return $problem;
                }
            }
        }

        return null;
    }

    public static function kind(mixed $value): string
    {
        return match (true) {
            is_bool($value) => 'boolean',
            is_int($value), is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) => array_is_list($value) ? 'list' : 'object',
            default => 'null',
        };
    }

    /**
     * Every value found at $key anywhere in $value (objects and lists, any depth).
     *
     * @return list<mixed>
     */
    public static function pluck(mixed $value, string $key): array
    {
        if (!is_array($value)) {
            return [];
        }
        $found = [];
        foreach ($value as $k => $v) {
            if ($k === $key) {
                $found[] = $v;
            }
            array_push($found, ...self::pluck($v, $key));
        }

        return $found;
    }
}
