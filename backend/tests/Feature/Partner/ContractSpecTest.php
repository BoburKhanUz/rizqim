<?php

namespace Tests\Feature\Partner;

use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H0-S0: the generated API document (packages/api-spec/openapi.json, which the TypeScript and Dart clients
 * are generated from) says what the fixtures say. For every 200 fixture: the document has the operation, the
 * fixture's answer fits its 200 schema with EXACTLY the schema's keys, every coded value is one of the schema's enum,
 * and the fixture's request fits the request schema. So a shape cannot be changed in the code (PartnerShapes, a form
 * request) without the fixtures, nor a fixture without the code.
 *
 * Reads the committed document: after a change run `php artisan api-spec:export` (CI's `--check` holds the document
 * to the code). PARTNER_SPEC=/path/of/another/export reads that file instead (a look before the export is committed).
 */
class ContractSpecTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $spec;

    protected function setUp(): void
    {
        parent::setUp();
        $path = getenv('PARTNER_SPEC') ?: dirname(base_path()) . '/packages/api-spec/openapi.json';
        $this->spec = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_every_answer_fixture_fits_the_200_schema_of_its_operation_key_for_key(): void
    {
        $checked = [];
        foreach (PartnerContract::names() as $name) {
            $fixture = PartnerContract::fixture($name);
            if (($fixture['status'] ?? null) !== 200) {
                continue;
            }
            [$path, $operation] = $this->operation($fixture['request']['method'], $fixture['request']['path'], $name);
            $schema = $operation['responses']['200']['content']['application/json']['schema'] ?? null;
            $this->assertNotNull($schema, "{$name}: {$path} documents no 200 body");
            if ($name === 'branches.list') {
                // `pause` is there in a store with the partner app only: the one key an answer may lack
                $row = $schema['properties']['data']['items'];
                $this->assertSame(['pause'], array_values(array_diff(array_keys($row['properties']), $row['required'])));
                $schema['properties']['data']['items']['required'][] = 'pause';
            }
            if ($name === 'stop_list.list') {
                // The same with `closes`
                $row = $schema['properties']['data']['properties']['entries']['items'];
                $this->assertSame(['closes'], array_values(array_diff(array_keys($row['properties']), $row['required'])));
                $schema['properties']['data']['properties']['entries']['items']['required'][] = 'closes';
            }
            $this->assertSame([], $this->problems($schema, $fixture['response'], '$'), "{$name} does not fit the 200 schema of {$fixture['request']['method']} {$path}");
            $checked[$fixture['request']['method'] . ' ' . $path] = true;
        }
        $this->assertCount(23, $checked, 'Every H0, H1 and H2 operation (and GET /owner/branches, /owner/stop-list and /owner/reports/day-story) has a 200 fixture that was held to the document');
    }

    public function test_every_request_fixture_fits_the_request_schema(): void
    {
        $bodies = 0;
        foreach (PartnerContract::names() as $name) {
            $fixture = PartnerContract::fixture($name);
            if (!isset($fixture['request']) || $name === 'error.422.validation') {
                continue;
            }
            [$path, $operation] = $this->operation($fixture['request']['method'], $fixture['request']['path'], $name);
            $query = array_column(array_filter($operation['parameters'] ?? [], fn (array $p) => $p['in'] === 'query'), 'name');
            $this->assertSame([], array_values(array_diff(array_keys($fixture['request']['query'] ?? []), $query)), "{$name}: a query parameter the document does not know");

            $body = $fixture['request']['body'];
            $schema = $operation['requestBody']['content']['application/json']['schema'] ?? null;
            if ($schema === null) {
                $this->assertNull($body, "{$name}: {$path} takes no body");

                continue;
            }
            $bodies++;
            $this->assertSame([], $this->problems($schema, $body ?? [], '$', request: true), "{$name}: the request does not fit the request schema of {$path}");
        }
        $this->assertGreaterThanOrEqual(9, $bodies);
    }

    public function test_the_document_names_the_guards_and_the_refusals_of_every_operation(): void
    {
        $found = [];
        foreach ($this->spec['paths'] as $path => $operations) {
            if (preg_match('#^/v1/(staff/alerts|staff/app|staff/orders/\{uuid\}/cancel-preview|pos/order-alerts|me/order-alert|partner/|owner/branches/\{id\}/pause)#', $path) !== 1) {
                continue;
            }
            foreach ($operations as $method => $operation) {
                $key = strtoupper($method) . " {$path}";
                $found[] = $key;
                $headers = array_column(array_filter($operation['parameters'] ?? [], fn (array $p) => $p['in'] === 'header'), 'name');
                $this->assertSame(str_contains($key, ' /v1/pos/'), in_array('Idempotency-Key', $headers, true), $key);
                $this->assertSame($key === 'GET /v1/staff/alerts', in_array('If-None-Match', $headers, true), $key);
                foreach (['200', '401', '403'] as $status) {
                    $this->assertArrayHasKey($status, $operation['responses'], "{$key}: no {$status}");
                }
                $built = !in_array(str_replace(' /v1/', ' ', $key), ContractRoutesTest::NOT_BUILT, true);
                $this->assertSame(!$built, isset($operation['responses']['501']), "{$key}: 501 is documented while it is answered, no longer");
                $this->assertSame(str_contains($key, 'alerts/test') && !str_contains($key, 'confirm') || str_starts_with($key, 'POST /v1/partner/alert-settings/sms-phones'), isset($operation['responses']['429']), "{$key}: 429 where a limit of its own holds");
                $this->assertSame(['Partner app'], $operation['tags'], $key);
                $this->assertNotSame('', trim($operation['summary'] ?? ''), $key);
            }
        }
        $this->assertCount(20, $found);
        // Every refusal fixture is of a status its operation documents
        foreach (PartnerContract::names() as $name) {
            $fixture = PartnerContract::fixture($name);
            if (isset($fixture['request'])) {
                [$path, $operation] = $this->operation($fixture['request']['method'], $fixture['request']['path'], $name);
                $this->assertArrayHasKey((string) $fixture['status'], $operation['responses'], "{$name}: {$path}");
            }
        }
    }

    public function test_expect_status_is_an_optional_field_of_the_older_status_route(): void
    {
        $operation = $this->spec['paths']['/v1/staff/orders/{uuid}/status']['post'];
        $schema = $operation['requestBody']['content']['application/json']['schema'];
        $schema = isset($schema['$ref']) ? $this->spec['components']['schemas'][basename($schema['$ref'])] : $schema;
        $this->assertArrayHasKey('expect_status', $schema['properties']);
        $this->assertNotContains('expect_status', $schema['required'] ?? []);
        $this->assertArrayHasKey('409', $operation['responses']);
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
                if (($extra = array_diff(array_keys($value), array_keys($properties))) !== []) {
                    $problems[] = "{$path}: keys the schema does not have: " . implode(', ', $extra);
                }
                if (!$request) {
                    if (($missing = array_diff(array_keys($properties), array_keys($value))) !== []) {
                        $problems[] = "{$path}: keys the fixture does not have: " . implode(', ', $missing);
                    }
                    if (($notRequired = array_diff(array_keys($properties), $schema['required'] ?? [])) !== []) {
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
