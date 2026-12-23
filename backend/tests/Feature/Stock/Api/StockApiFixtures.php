<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Shifts\CashMovementType;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\IngredientStock;
use App\Models\PosShift;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Costing\Api\CostingApiFixtures;

/**
 * A2: the stock endpoints (/owner/stock/*) called as the lifecycle store's owner (or another user), with helpers for
 * a receipt, a bozorlik expense and the balance a branch holds.
 */
trait StockApiFixtures
{
    use CostingApiFixtures;

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    protected function stock(string $method, string $uri, array $data = [], ?User $as = null, array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($as ?? $this->owner, 'sanctum')->withHeaders($headers)->json($method, "/api/v1/owner/stock{$uri}", $data);
    }

    /**
     * POST /owner/stock/receipts: lines as [ingredient, quantity, unit, amount|null].
     *
     * @param  list<array{0: \App\Models\Ingredient, 1: string|int, 2: string, 3?: string|null}>  $lines
     * @param  array<string, mixed>  $extra
     */
    protected function receive(array $lines, ?User $as = null, array $extra = [], ?string $key = null, ?Branch $branch = null): TestResponse
    {
        $body = array_merge([
            'branch_id' => ($branch ?? $this->branch)->id,
            'idempotency_key' => $key ?? (string) Str::uuid(),
            'lines' => array_map(fn (array $line) => array_filter([
                'ingredient_id' => $line[0]->id, 'quantity' => (string) $line[1], 'unit' => $line[2], 'amount' => $line[3] ?? null,
            ], fn ($value) => $value !== null), $lines),
        ], $extra);

        return $this->stock('POST', '/receipts', $body, $as);
    }

    protected function received(TestResponse $response): StockReceipt
    {
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getContent());

        return StockReceipt::where('uuid', $response->json('data.receipt.uuid'))->firstOrFail();
    }

    /**
     * A shift's cash taken out for shopping.
     */
    protected function expense(string $category, string $amount, ?Branch $branch = null, ?string $note = null, ?string $at = null): CashMovement
    {
        $branch ??= $this->branch;
        $shift = PosShift::where('branch_id', $branch->id)->first() ?? PosShift::create([
            'store_id' => $branch->store_id, 'branch_id' => $branch->id, 'business_date' => now()->toDateString(), 'status' => 'open',
            'opened_by' => $this->owner->id, 'opened_at' => now()->subHours(2), 'opening_cash' => '0',
        ]);
        $at ??= now()->subMinutes(5)->toDateTimeString();

        return CashMovement::create([
            'store_id' => $branch->store_id, 'branch_id' => $branch->id, 'shift_id' => $shift->id, 'type' => CashMovementType::PURCHASE->value,
            'category' => $category, 'amount' => $amount, 'note' => $note, 'user_id' => $this->owner->id, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /**
     * @return array{0: string|null, 1: string|null} quantity and average the branch holds
     */
    protected function held(\App\Models\Ingredient $ingredient, ?Branch $branch = null): array
    {
        $row = IngredientStock::where('branch_id', ($branch ?? $this->branch)->id)->where('ingredient_id', $ingredient->id)->first();

        return [$row?->quantity === null ? null : (string) $row->quantity, $row?->avg_cost === null ? null : (string) $row->avg_cost];
    }
}
