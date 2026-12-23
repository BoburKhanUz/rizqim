<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\RolePermissionOverride;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockWriteoff;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * A3: the stock control endpoints (/owner/stock/counts, /writeoffs, /thresholds, /waste, /no-recipe) called as the
 * lifecycle store's people, with helpers for a count taken through its states over the API, a write-off, rows posted
 * straight to the ledger as the sweeper posts them, and the walk over an answer's keys the leak guards use.
 */
trait StockControlApiFixtures
{
    use StockApiFixtures;

    private int $soldLines = 800_000;

    /** A key that tells what the ledger holds or expects: never in an answer to somebody who only counts */
    public const LEDGER_KEY = '/(^|_)(expected|difference|differing|balance|balances|quantity_after|variance|opening|closing|theoretical|actual|after_count|days_left|min_quantity|low|negative|shortage|surplus)(_|$)/i';

    /** A key that names money on a stock answer */
    public const SOM_KEY = '/(^|_)(cost|costs|amount|amounts|value|price|prices|total|totals|sum|avg|average|paid|revenue)(_|$)/i';

    /**
     * A member of the floor staff who only counts: a cook holding stock.count and nothing else of the stock pages.
     */
    protected function counter(?Branch $branch = null, UserRole $role = UserRole::COOK): User
    {
        $this->grant($role, Permission::STOCK_COUNT);

        return $this->makeStaff($role, $branch ?? $this->branch);
    }

    /** An override row written past the service (PermissionService refuses stock.adjust and costs.* for a floor role). */
    protected function strayOverride(UserRole $role, Permission $permission): void
    {
        RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => $role->value, 'permission' => $permission->value, 'allowed' => true]);
        PermissionService::forgetStore($this->store->id);
    }

    /**
     * @param  list<StockPosting>  $postings
     * @return list<StockMovement>
     */
    protected function ledgerPost(array $postings, ?CarbonInterface $postedAt = null): array
    {
        $ledger = app(StockLedger::class);

        return $ledger->locked($this->store->id, fn () => $ledger->post($this->store->id, $postings, $postedAt));
    }

    /** A sold line that took $quantity at $occurredAt, posted now (the sweeper comes later than the sale). */
    protected function sell(Ingredient $ingredient, string $quantity, ?CarbonInterface $occurredAt = null, ?Branch $branch = null): StockMovement
    {
        return $this->ledgerPost([StockPosting::sale(($branch ?? $this->branch)->id, $ingredient->id, $quantity, ++$this->soldLines, $occurredAt ?? now())])[0];
    }

    protected function openCount(?User $as = null, ?Branch $branch = null, ?string $key = null): TestResponse
    {
        return $this->stock('POST', '/counts', ['branch_id' => ($branch ?? $this->branch)->id], $as, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    /**
     * PUT /counts/{uuid}/lines: lines as [ingredient, quantity|null, unit?].
     *
     * @param  list<array{0: Ingredient, 1: string|null, 2?: string}>  $lines
     */
    protected function typeLines(string $uuid, array $lines, ?User $as = null): TestResponse
    {
        return $this->stock('PUT', "/counts/{$uuid}/lines", ['lines' => array_map(
            fn (array $line) => ['ingredient_id' => $line[0]->id, 'quantity' => $line[1], 'unit' => $line[2] ?? 'kg'],
            $lines,
        )], $as);
    }

    /**
     * A count opened, typed and submitted over the API by $by.
     *
     * @param  list<array{0: Ingredient, 1: string|null, 2?: string}>  $lines
     */
    protected function submittedCount(array $lines, ?User $by = null, ?Branch $branch = null): StockCount
    {
        $uuid = (string) $this->openCount($by, $branch)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, $lines, $by)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/submit", [], $by)->assertOk();

        return StockCount::where('uuid', $uuid)->firstOrFail();
    }

    /**
     * The same, approved by $approver (default: the owner).
     *
     * @param  list<array{0: Ingredient, 1: string|null, 2?: string}>  $lines
     */
    protected function postedCount(array $lines, ?User $by = null, ?User $approver = null, ?Branch $branch = null): StockCount
    {
        $count = $this->submittedCount($lines, $by, $branch);
        $this->stock('POST', "/counts/{$count->uuid}/post", [], $approver ?? $this->owner)->assertOk()->assertJsonPath('data.already', false);

        return $count->refresh();
    }

    /**
     * POST /writeoffs: lines as [ingredient, quantity, unit?].
     *
     * @param  list<array{0: Ingredient, 1: string, 2?: string}>  $lines
     * @param  array<string, mixed>  $extra
     */
    protected function writeOff(array $lines, string $reason = 'spoiled', ?User $as = null, array $extra = [], ?string $key = null, ?Branch $branch = null): TestResponse
    {
        return $this->stock('POST', '/writeoffs', array_merge([
            'branch_id' => ($branch ?? $this->branch)->id,
            'reason' => $reason,
            'lines' => array_map(fn (array $line) => ['ingredient_id' => $line[0]->id, 'quantity' => $line[1], 'unit' => $line[2] ?? 'kg'], $lines),
        ], $extra), $as, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    protected function writtenOff(TestResponse $response): StockWriteoff
    {
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getContent());

        return StockWriteoff::where('uuid', $response->json('data.writeoff.uuid'))->firstOrFail();
    }

    /**
     * Every key of an answer that matches $pattern, with its path: the whole body, an error's too.
     *
     * @return list<string>
     */
    protected function keysMatching(TestResponse $response, string $pattern): array
    {
        $found = [];
        $walk = function (mixed $node, string $path) use (&$walk, &$found, $pattern): void {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                if (is_string($key) && preg_match($pattern, $key) === 1) {
                    $found[] = "{$path}.{$key}";
                }
                $walk($value, "{$path}.{$key}");
            }
        };
        $walk($response->json(), '');

        return $found;
    }
}
