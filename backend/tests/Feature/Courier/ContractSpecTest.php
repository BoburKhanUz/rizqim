<?php

namespace Tests\Feature\Courier;

use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S0: the generated API document (packages/api-spec/openapi.json, which the TypeScript and Dart clients
 * are generated from) says what the fixtures say. For every 200 fixture: the document has the operation, the
 * fixture's answer fits its 200 schema with EXACTLY the schema's keys (no key of an object is optional, none is
 * missing from the schema, every coded value is one of the schema's enum), and the fixture's request fits the
 * request schema. So a shape cannot be changed in the code (CourierShapes, a form request) without the fixtures, nor
 * a fixture without the code.
 *
 * Reads the committed document: after a change run `php artisan api-spec:export` (CI's `--check` holds the document
 * to the code).
 */
class ContractSpecTest extends TestCase
{
    /** Objects whose keys are optional by design: each key is present only with its own reject reason (7.2) */
    private const OPTIONAL_KEYS = ['$.data.results[].data'];

    /** Single keys that are there for some callers only: `cash_balance` of the live list (K2: courier_cash.manage); of such a shift only: `over_hours` */
    private const OPTIONAL_FIELDS = ['$.data[].cash_balance', '$.data[].mock_location', '$.data[].over_hours', '$.data.courier_gps'];

    /** @var array<string, mixed> */
    private array $spec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spec = json_decode((string) file_get_contents(dirname(base_path()) . '/packages/api-spec/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_every_answer_fixture_fits_the_200_schema_of_its_operation_key_for_key(): void
    {
        $checked = [];
        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            if (($fixture['status'] ?? null) !== 200) {
                continue;
            }
            [$path, $operation] = $this->operation($fixture['request']['method'], $fixture['request']['path'], $name);
            $schema = $operation['responses']['200']['content']['application/json']['schema'] ?? null;
            $this->assertNotNull($schema, "{$name}: {$path} documents no 200 body");
            $problems = $this->problems($schema, $fixture['response'], '$');
            $this->assertSame([], $problems, "{$name} does not fit the 200 schema of {$fixture['request']['method']} {$path}");
            $checked[$fixture['request']['method'] . ' ' . $path] = true;
        }
        $this->assertCount(40, $checked, 'Every operation of the courier app (21 of K1, 14 of K2 with the till\'s four, 2 of K3, 3 of the couriers\' earnings) has a 200 fixture that was held to the document');
    }

    public function test_every_request_fixture_fits_the_request_schema(): void
    {
        $bodies = 0;
        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            if (!isset($fixture['request']) || in_array($fixture['status'], [400, 401, 422], true)) {
                continue;
            }
            [$path, $operation] = $this->operation($fixture['request']['method'], $fixture['request']['path'], $name);
            $query = array_column(array_filter($operation['parameters'] ?? [], fn (array $p) => $p['in'] === 'query'), 'name');
            $this->assertSame([], array_values(array_diff(array_keys($fixture['request']['query'] ?? []), $query)), "{$name}: a query parameter the document does not know");

            $body = $fixture['request']['body'];
            $schema = $operation['requestBody']['content']['application/json']['schema'] ?? null;
            if ($schema === null) {
                $this->assertContains($body, [null, []], "{$name}: {$path} takes no body");

                continue;
            }
            $bodies++;
            $this->assertSame([], $this->problems($schema, $body ?? [], '$', request: true), "{$name}: the request does not fit the request schema of {$path}");
        }
        $this->assertGreaterThan(40, $bodies);
    }

    public function test_the_document_names_the_guards_of_every_operation(): void
    {
        foreach ($this->spec['paths'] as $path => $operations) {
            if (preg_match('#^/v1/(courier|dispatch)/#', $path) !== 1) {
                continue;
            }
            foreach ($operations as $method => $operation) {
                $key = strtoupper($method) . " {$path}";
                $headers = [];
                foreach ($operation['parameters'] ?? [] as $parameter) {
                    if ($parameter['in'] === 'header') {
                        $headers[$parameter['name']] = $parameter['required'] ?? false;
                    }
                }
                // Every write but sync and the positions: a required Idempotency-Key
                $this->assertSame($method !== 'get' && !in_array($path, ['/v1/courier/sync', '/v1/courier/locations'], true), ($headers['Idempotency-Key'] ?? false) === true, $key);
                // The two polled answers are conditional GETs
                $this->assertSame(in_array($key, ['GET /v1/courier/me', 'GET /v1/courier/deliveries'], true), array_key_exists('If-None-Match', $headers), $key);
                // K1-S1 and K1-S2 built every route: none documents the 501 of the contract's first wave any more
                // The positions know no store, no flag and no role: 401 is their only gate
                foreach ($path === '/v1/courier/locations' ? ['200', '401', '413', '422', '503'] : ['200', '401', '403'] as $status) {
                    $this->assertArrayHasKey($status, $operation['responses'], "{$key}: no {$status}");
                }
                // K2: documented exactly as long as it is what the route answers
                $listed = strtoupper($method) . ' ' . preg_replace('/\{courier_?id\}/i', '{courier_id}', substr($path, strlen('/v1/')));
                $this->assertSame(in_array($listed, [...ContractRoutesTest::NOT_BUILT, ...TrackingContractTest::NOT_BUILT], true), isset($operation['responses']['501']), "{$key}: 501");
                $this->assertContains($operation['tags'][0], ['Courier app', 'Dispatch'], $key);
                $this->assertNotSame('', trim($operation['summary'] ?? ''), $key);
            }
        }
    }

    /**
     * @return array{0: string, 1: array<string, mixed>} the document's path and operation of a fixture's request
     */
    private function operation(string $method, string $requestPath, string $name): array
    {
        $requestPath = substr($requestPath, strlen('/api'));
        foreach ($this->spec['paths'] as $path => $operations) {
            $pattern = '#^' . preg_replace('#\\\{[a-zA-Z_]+\\\}#', '[^/]+', preg_quote($path, '#')) . '$#';
            if (preg_match($pattern, $requestPath) === 1 && isset($operations[strtolower($method)])) {
                return [$path, $operations[strtolower($method)]];
            }
        }
        $this->fail("{$name}: the document has no {$method} {$requestPath}");
    }

    /**
     * Where $value does not fit $schema. An answer must have exactly the schema's keys; a request (`$request`) may
     * leave out what the schema does not require.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function problems(array $schema, mixed $value, string $path, bool $request = false): array
    {
        if (isset($schema['$ref'])) {
            $schema = $this->spec['components']['schemas'][basename($schema['$ref'])];
        }
        if (isset($schema['anyOf'])) {
            $all = [];
            foreach ($schema['anyOf'] as $branch) {
                $problems = $this->problems($branch, $value, $path, $request);
                if ($problems === []) {
                    return [];
                }
                array_push($all, ...$problems);
            }

            return $all;
        }
        $types = (array) ($schema['type'] ?? []);
        if ($value === null) {
            return in_array('null', $types, true) || ($request && $types === []) ? [] : ["{$path}: null where the schema says " . json_encode($schema['type'] ?? $schema)];
        }
        if (isset($schema['enum'])) {
            return in_array($value, $schema['enum'], true) ? [] : ["{$path}: " . json_encode($value) . ' is not one of ' . json_encode($schema['enum'])];
        }
        if (isset($schema['const'])) {
            return $value === $schema['const'] ? [] : ["{$path}: " . json_encode($value) . ' is not ' . json_encode($schema['const'])];
        }
        $type = array_values(array_diff($types, ['null']))[0] ?? null;

        switch ($type) {
            case 'object':
                if (!is_array($value) || ($value !== [] && array_is_list($value))) {
                    return ["{$path}: not an object"];
                }
                $properties = $schema['properties'] ?? null;
                if ($properties === null) {
                    return $value === [] || $request ? [] : ["{$path}: the schema describes no keys, the fixture has " . implode(', ', array_keys($value))];
                }
                $problems = [];
                $normalized = preg_replace('/\[\d+\]/', '[]', $path);
                $optional = $request || in_array($normalized, self::OPTIONAL_KEYS, true);
                if (($extra = array_diff(array_keys($value), array_keys($properties))) !== []) {
                    $problems[] = "{$path}: keys the schema does not have: " . implode(', ', $extra);
                }
                if (!$optional) {
                    $sometimes = array_filter(array_keys($properties), fn (string $key) => in_array("{$normalized}.{$key}", self::OPTIONAL_FIELDS, true));
                    if (($missing = array_diff(array_keys($properties), array_keys($value), $sometimes)) !== []) {
                        $problems[] = "{$path}: keys the fixture does not have: " . implode(', ', $missing);
                    }
                    if (($notRequired = array_diff(array_keys($properties), $schema['required'] ?? [], $sometimes)) !== []) {
                        $problems[] = "{$path}: the schema leaves optional: " . implode(', ', $notRequired);
                    }
                } elseif (($missing = array_diff($schema['required'] ?? [], array_keys($value))) !== []) {
                    $problems[] = "{$path}: required keys missing: " . implode(', ', $missing);
                }
                foreach ($value as $key => $child) {
                    if (isset($properties[$key])) {
                        array_push($problems, ...$this->problems($properties[$key], $child, "{$path}.{$key}", $request));
                    }
                }

                return $problems;
            case 'array':
                if (!is_array($value) || !array_is_list($value)) {
                    return ["{$path}: not a list"];
                }
                $problems = [];
                foreach ($value as $index => $child) {
                    array_push($problems, ...$this->problems($schema['items'] ?? [], $child, "{$path}[{$index}]", $request));
                }

                return $problems;
            case 'string':
                return is_string($value) ? [] : ["{$path}: not a string"];
            case 'integer':
                return is_int($value) ? [] : ["{$path}: not an integer"];
            case 'number':
                return is_int($value) || is_float($value) ? [] : ["{$path}: not a number"];
            case 'boolean':
                return is_bool($value) ? [] : ["{$path}: not a boolean"];
            default:
                return $request ? [] : ["{$path}: the schema has no type"];
        }
    }
}
