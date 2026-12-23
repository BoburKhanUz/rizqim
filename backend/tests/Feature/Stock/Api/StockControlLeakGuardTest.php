<?php

namespace Tests\Feature\Stock\Api;

use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\StockCount;
use App\Models\StockWriteoff;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A3 leak guards (owner decisions 1 and 4, 23.12.2026).
 *
 * THE BLIND COUNT: somebody who holds stock.count and not an approver's stock.adjust types what is on the shelf and
 * is told nothing of what the books hold: no expected quantity, no difference, no balance, no so'm, not on a
 * success, a replay or a refusal, before the approval or after it.
 *
 * MONEY: a so'm figure of a write-off, the waste report, the variance or the no-recipe list needs a cost permission
 * AND the owner's or a manager's role; for everybody else the key itself is absent.
 *
 * Both walk every key of every answer and look for figures that exist nowhere but in the ledger.
 */
class StockControlLeakGuardTest extends TestCase
{
    use RefreshDatabase;
    use StockControlApiFixtures;

    // 37.731 kg of rice at an average of 12 345.2862 so'm a kg. The counter finds 36.5 kg: 1.231 kg short.
    private const HELD = '37.731';

    private const COUNTED = '36.5';

    private const SHORT = '1.231';

    /** What only the ledger knows about quantities */
    private const LEDGER_SECRETS = [self::HELD, self::SHORT, '3.731', '0.231'];

    /** What only the ledger knows about so'm: the average, the receipts, a 2 kg write-off (24 690.57), the shortage (15 197.05), the dish's revenue */
    private const MONEY_SECRETS = ['12345.', '490490', '46060', '24690', '15197', '777000'];

    private Ingredient $rice;

    private Ingredient $oil;

    private StockCount $earlier;

    private StockCount $cancelled;

    private StockWriteoff $writeoff;

    /** @var list<string> the answers scanned */
    private array $scanned = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        // Whole seconds: a timestamp's fraction must not look like a quantity
        Carbon::setTestNow(now()->addDay()->startOfDay()->addHours(9));
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->oil = $this->ingredient("Yog'", 'l');
        $this->received($this->receive([[$this->rice, '39.731', 'kg', '490490.57']]));
        // An approved count (34 of 37.731 would be too easy: it finds 3.731 kg more than the 36 typed), a cancelled one
        $this->later();
        $this->earlier = $this->postedCount([[$this->rice, '36', 'kg']], $this->manager);
        $this->later();
        $this->received($this->receive([[$this->rice, '3.731', 'kg', '46060.26']]));
        $this->cancelled = $this->submittedCount([[$this->rice, '30', 'kg']], $this->manager);
        $this->stock('POST', "/counts/{$this->cancelled->uuid}/cancel", ['reason' => 'Sinov'])->assertOk();
        // 2 kg written off; the books hold 37.731 kg now
        $this->writeoff = $this->writtenOff($this->writeOff([[$this->rice, '2', 'kg']]));
        $this->later();
        $this->assertSame('37.731000', $this->held($this->rice)[0]);
        // A dish sold without a recipe, for the no-recipe list's revenue
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['branch_id' => $this->branch->id]);
        $item = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'variant_name' => 'Regular', 'quantity' => 3, 'unit_price' => 259000, 'total_price' => 777000]);
        OrderItemCost::query()->create([
            'order_item_id' => $item->id, 'order_id' => $order->id, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_variant_id' => $this->variant->id,
            'business_date' => now()->toDateString(), 'sold_at' => now(), 'quantity' => 3, 'status' => OrderItemCost::NO_RECIPE, 'computed_at' => now(),
        ]);
        $this->saveRecipe(RecipeTarget::INGREDIENT, $this->ingredient('Zirvak', 'kg', null, 'prepared')->id, [[$this->rice, 1, 'kg']]);
    }

    /** A minute later: a count's period is cut by instants, and two things at the same second are in neither. */
    private function later(): void
    {
        Carbon::setTestNow(now()->addMinute());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * The answer has one of the statuses, none of the forbidden keys and none of the secret figures.
     *
     * @param  list<int>  $statuses
     * @param  list<string>  $patterns  key patterns that must not match
     * @param  list<string>  $secrets
     */
    private function assertSilent(string $label, TestResponse $response, array $statuses, array $patterns, array $secrets): TestResponse
    {
        $this->assertContains($response->getStatusCode(), $statuses, "{$label}: " . $response->getContent());
        foreach ($patterns as $pattern) {
            $this->assertSame([], $this->keysMatching($response, $pattern), $label);
        }
        // Random UUIDs can contain a secret digit run by chance: scan with them removed
        $body = (string) preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '', (string) $response->getContent());
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $body, "{$label}: {$secret}");
        }
        $this->scanned[] = $label;

        return $response;
    }

    private function blind(string $label, TestResponse $response, int ...$statuses): TestResponse
    {
        return $this->assertSilent($label, $response, $statuses ?: [200], [self::LEDGER_KEY, self::SOM_KEY], [...self::LEDGER_SECRETS, ...self::MONEY_SECRETS]);
    }

    private function moneyless(string $label, TestResponse $response, int ...$statuses): TestResponse
    {
        return $this->assertSilent($label, $response, $statuses ?: [200], [self::SOM_KEY], self::MONEY_SECRETS);
    }

    /**
     * Everything somebody who only counts can call, successes, replays and refusals, rolled back afterwards.
     * $stockPages: whether they are refused the other stock pages too (a manager without stock.adjust reads them).
     */
    private function walkBlind(string $who, User $user, bool $stockPages = true): void
    {
        $branch = "branch_id={$this->branch->id}";
        $refused = null;
        DB::beginTransaction();
        try {
            // Other people's counts of the branch: the header and what was typed, nothing of what the approval found
            // Other people's counts of the branch do not exist for them: not listed, 404 like an unknown one, whatever
            // their state (a posted count's typed quantity IS the balance of that instant)
            $list = $this->blind("{$who} GET /counts", $this->stock('GET', "/counts?{$branch}", [], $user));
            $this->assertSame([], $list->json('data.counts'));
            $this->assertSame([], $this->blind("{$who} GET /counts?status=posted", $this->stock('GET', "/counts?{$branch}&status=posted", [], $user))->json('data.counts'));
            $this->blind("{$who} GET /counts?status (bad)", $this->stock('GET', "/counts?{$branch}&status=all", [], $user), 422);
            $unknown = $this->blind("{$who} GET /counts/{unknown}", $this->stock('GET', '/counts/' . Str::uuid(), [], $user), 404)->json();
            foreach (['posted' => $this->earlier, 'cancelled' => $this->cancelled] as $state => $foreign) {
                $this->assertSame($unknown, $this->blind("{$who} GET /counts/{{$state}}", $this->stock('GET', "/counts/{$foreign->uuid}", [], $user), 404)->json());
                $this->assertSame($unknown, $this->blind("{$who} PUT lines ({$state})", $this->typeLines((string) $foreign->uuid, [[$this->rice, '1', 'kg']], $user), 404)->json());
                $this->assertSame($unknown, $this->blind("{$who} POST submit ({$state})", $this->stock('POST', "/counts/{$foreign->uuid}/submit", [], $user), 404)->json());
                $this->assertSame($unknown, $this->blind("{$who} POST cancel ({$state})", $this->stock('POST', "/counts/{$foreign->uuid}/cancel", ['reason' => 'Xato'], $user), 404)->json());
            }

            // Somebody else's OPEN count: they learn that one is open, not which one, and reach none of it
            DB::beginTransaction();
            try {
                $theirs = $this->submittedCount([[$this->rice, '35', 'kg']], $this->manager);
                $taken = $this->blind("{$who} POST /counts (somebody else's is open)", $this->openCount($user), 409)->assertJsonPath('data.reason', 'count_open');
                $this->assertSame(['reason' => 'count_open'], $taken->json('data'));
                $this->assertStringNotContainsString((string) $theirs->uuid, (string) $taken->getContent());
                $this->assertSame([], $this->blind("{$who} GET /counts (somebody else's is open)", $this->stock('GET', "/counts?{$branch}", [], $user))->json('data.counts'));
                $this->assertSame($unknown, $this->blind("{$who} GET /counts/{somebody else's}", $this->stock('GET', "/counts/{$theirs->uuid}", [], $user), 404)->json());
                $this->assertSame($unknown, $this->blind("{$who} POST cancel (somebody else's)", $this->stock('POST', "/counts/{$theirs->uuid}/cancel", ['reason' => 'Xato'], $user), 404)->json());
            } finally {
                DB::rollBack();
            }

            // Opening: without a key, with one, the retry, and a second count while the first is open
            $key = (string) Str::uuid();
            $this->blind("{$who} POST /counts (428)", $this->stock('POST', '/counts', ['branch_id' => $this->branch->id], $user), 428);
            $this->blind("{$who} POST /counts (bad key)", $this->stock('POST', '/counts', ['branch_id' => $this->branch->id, 'idempotency_key' => 'x'], $user), 422);
            $uuid = (string) $this->blind("{$who} POST /counts", $this->openCount($user, null, $key), 201)->json('data.count.uuid');
            $this->blind("{$who} POST /counts (replay)", $this->openCount($user, null, $key))->assertJsonPath('data.replayed', true);
            // Their own open count is named to them
            $this->blind("{$who} POST /counts (open)", $this->openCount($user), 409)->assertJsonPath('data.reason', 'count_open')->assertJsonPath('data.uuid', $uuid);
            $this->blind("{$who} POST /counts (key of another branch)", $this->openCount($user, $this->otherBranch, $key), 403, 409);

            // Typing: the pick list, saved lines, every refusal
            $detail = $this->blind("{$who} GET /counts/{draft}", $this->stock('GET', "/counts/{$uuid}", [], $user));
            $this->assertSame(['count', 'lines', 'ingredients'], array_keys($detail->json('data')));
            $this->assertSame(['id', 'name', 'base_unit'], array_keys($detail->json('data.ingredients.0')));
            $this->blind("{$who} POST submit (empty)", $this->stock('POST', "/counts/{$uuid}/submit", [], $user), 422);
            $saved = $this->blind("{$who} PUT lines", $this->typeLines($uuid, [[$this->rice, self::COUNTED, 'kg'], [$this->oil, '0', 'l']], $user));
            $this->assertSame(['ingredient_id', 'name', 'base_unit', 'quantity'], array_keys($saved->json('data.lines.0')));
            $this->blind("{$who} PUT lines (again)", $this->typeLines($uuid, [[$this->rice, '36500', 'g']], $user));
            $this->blind("{$who} PUT lines (unit)", $this->typeLines($uuid, [[$this->rice, '1', 'l']], $user), 422);
            $this->blind("{$who} PUT lines (huge)", $this->typeLines($uuid, [[$this->rice, '99999999', 'kg']], $user), 422);
            $this->blind("{$who} PUT lines (negative)", $this->typeLines($uuid, [[$this->rice, '-1', 'kg']], $user), 422);
            $this->blind("{$who} PUT lines (empty)", $this->stock('PUT', "/counts/{$uuid}/lines", ['lines' => []], $user), 422);
            $this->blind("{$who} PUT lines (unknown)", $this->stock('PUT', "/counts/{$uuid}/lines", ['lines' => [['ingredient_id' => 999999, 'quantity' => '1', 'unit' => 'kg']]], $user), 422);

            // Submitting, and what a submitted count answers
            $this->blind("{$who} POST submit", $this->stock('POST', "/counts/{$uuid}/submit", [], $user))->assertJsonPath('data.count.status', 'submitted');
            $this->blind("{$who} POST submit (again)", $this->stock('POST', "/counts/{$uuid}/submit", [], $user));
            $this->blind("{$who} PUT lines (submitted)", $this->typeLines($uuid, [[$this->rice, '1', 'kg']], $user), 409);
            $this->blind("{$who} GET /counts/{submitted}", $this->stock('GET', "/counts/{$uuid}", [], $user));
            $this->assertSame([$uuid], array_column($this->blind("{$who} GET /counts?status=submitted", $this->stock('GET', "/counts?{$branch}&status=submitted", [], $user))->json('data.counts'), 'uuid'));
            $this->blind("{$who} POST cancel (submitted)", $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Xato'], $user), 403)->assertJsonPath('data.reason', 'not_own_draft');
            $this->blind("{$who} POST cancel (no reason)", $this->stock('POST', "/counts/{$uuid}/cancel", [], $user), 403, 422);

            // The approver's calls, on their own count and on an approved one
            // (refused before the count is looked up: the same answer for a count that does not exist)
            foreach ([$uuid, (string) $this->earlier->uuid, (string) Str::uuid()] as $target) {
                $refusals = [
                    $this->blind("{$who} GET review", $this->stock('GET', "/counts/{$target}/review", [], $user), 403)->json(),
                    $this->blind("{$who} GET variance", $this->stock('GET', "/counts/{$target}/variance", [], $user), 403)->json(),
                    $this->blind("{$who} POST post", $this->stock('POST', "/counts/{$target}/post", [], $user), 403)->json(),
                    $this->blind("{$who} POST reopen", $this->stock('POST', "/counts/{$target}/reopen", ['reason' => 'Xato'], $user), 403)->json(),
                ];
                $refused ??= $refusals;
                $this->assertSame($refused, $refusals, "{$who}: {$target}");
            }
            $this->blind("{$who} POST /writeoffs/{uuid}/void", $this->stock('POST', "/writeoffs/{$this->writeoff->uuid}/void", ['reason' => 'Xato'], $user), 403);
            if ($stockPages) {
                foreach (['/balances', '/balances?low=1', '/movements', '/receipts', '/purchases', '/writeoffs', '/waste', '/no-recipe'] as $uri) {
                    $this->blind("{$who} GET {$uri}", $this->stock('GET', $uri . (str_contains($uri, '?') ? '&' : '?') . $branch, [], $user), 403);
                }
                $this->blind("{$who} POST /writeoffs", $this->writeOff([[$this->rice, '500', 'kg']], 'spoiled', $user), 403);
                $this->blind("{$who} PUT /thresholds", $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [['ingredient_id' => $this->rice->id, 'min_quantity' => '1', 'unit' => 'kg']]], $user), 403);
            }

            // Sent back with a reason, fixed, sent again
            $this->stock('POST', "/counts/{$uuid}/reopen", ['reason' => 'Yog\'ni qayta sanang'])->assertOk();
            $this->blind("{$who} GET /counts/{reopened}", $this->stock('GET', "/counts/{$uuid}", [], $user))->assertJsonPath('data.count.reopen_reason', 'Yog\'ni qayta sanang');
            $this->blind("{$who} POST submit (after reopen)", $this->stock('POST', "/counts/{$uuid}/submit", [], $user));

            // Approved by the owner: the counter still reads only what they typed (1.231 kg were missing)
            $this->stock('POST', "/counts/{$uuid}/post")->assertOk()->assertJsonPath('data.count.differing_lines', 1);
            $posted = $this->blind("{$who} GET /counts/{own, posted}", $this->stock('GET', "/counts/{$uuid}", [], $user))->assertJsonPath('data.count.status', 'posted');
            $this->assertSame([['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'quantity' => '36.500000'], ['ingredient_id' => $this->oil->id, 'name' => "Yog'", 'base_unit' => 'l', 'quantity' => '0.000000']], $posted->json('data.lines'));
            $this->assertSame([$uuid], array_column($this->blind("{$who} GET /counts (after)", $this->stock('GET', "/counts?{$branch}", [], $user))->json('data.counts'), 'uuid'));
            $this->blind("{$who} POST submit (posted)", $this->stock('POST', "/counts/{$uuid}/submit", [], $user), 409);
            $this->blind("{$who} POST cancel (posted)", $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Xato'], $user), 403);

            // Their own draft is theirs to cancel
            $draft = (string) $this->blind("{$who} POST /counts (next)", $this->openCount($user), 201)->json('data.count.uuid');
            $this->blind("{$who} POST cancel (own draft, no reason)", $this->stock('POST', "/counts/{$draft}/cancel", [], $user), 422);
            $this->blind("{$who} POST cancel (own draft)", $this->stock('POST', "/counts/{$draft}/cancel", ['reason' => 'Adashdim'], $user))->assertJsonPath('data.count.status', 'cancelled');
            $this->blind("{$who} GET /counts/{own, cancelled}", $this->stock('GET', "/counts/{$draft}", [], $user));
        } finally {
            DB::rollBack();
        }
        // What their sign-in says they may do names the permission, no figure
        $this->app['auth']->forgetGuards();
        $this->assertSilent("{$who} GET /me/permissions", $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/permissions'), [200], [], [...self::LEDGER_SECRETS, ...self::MONEY_SECRETS]);
    }

    public function test_somebody_who_only_counts_is_told_nothing_of_what_the_books_hold(): void
    {
        $staff = [];
        foreach ([UserRole::COOK, UserRole::CASHIER, UserRole::WAITER, UserRole::HOSTESS, UserRole::COURIER] as $role) {
            $this->grant($role, Permission::STOCK_COUNT);
            $staff["{$role->value} (branch)"] = $this->makeStaff($role, $this->branch);
        }
        $staff['cook (store-wide)'] = $this->makeStaff(UserRole::COOK);
        foreach ($staff as $who => $user) {
            $this->walkBlind($who, $user);
        }
        $this->assertGreaterThanOrEqual(6 * 55, count($this->scanned));
    }

    public function test_a_stray_stock_adjust_row_does_not_open_the_floors_eyes(): void
    {
        // Rows written past the service: the approver's permission and the cost permissions, for roles that never get them
        $this->grant(UserRole::COOK, Permission::STOCK_COUNT);
        foreach ([UserRole::COOK, UserRole::WAITER] as $role) {
            $this->strayOverride($role, Permission::STOCK_ADJUST);
            foreach (Permission::costReaders() as $permission) {
                $this->strayOverride($role, $permission);
            }
        }
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $waiter = $this->makeStaff(UserRole::WAITER);
        $this->assertTrue(app(PermissionService::class)->has($waiter, Permission::STOCK_ADJUST));
        $this->assertTrue(app(PermissionService::class)->has($cook, Permission::COSTS_VIEW));

        $this->walkBlind('cook with stock.count and stray rows', $cook);
        // stock.adjust alone passes the route's permission check and opens nothing (security review S2): on a floor
        // role it counts for nothing, the count pages ask them for stock.count
        $this->stock('GET', "/counts?branch_id={$this->branch->id}", [], $waiter)->assertStatus(403);
        $this->openCount($waiter)->assertStatus(403);
        // With stock.count: a counter, blind, whatever the stray rows say
        $this->grant(UserRole::WAITER, Permission::STOCK_COUNT);
        $this->walkBlind('waiter with stock.count and stray rows', $waiter);
    }

    public function test_a_manager_whose_stock_adjust_was_taken_away_counts_blind(): void
    {
        $this->grant(UserRole::MANAGER, Permission::STOCK_ADJUST, false);
        // They still read the stock pages (stock.view is another grant); the count pages are blind for them
        $this->walkBlind('manager without stock.adjust', $this->makeStaff(UserRole::MANAGER, $this->branch), false);
        $this->walkBlind('store-wide manager without stock.adjust', $this->makeStaff(UserRole::MANAGER), false);
    }

    /**
     * Every A3 answer somebody without a cost figure can get, rolled back afterwards.
     */
    private function walkMoneyless(string $who, User $user, bool $approves): void
    {
        $branch = "branch_id={$this->branch->id}";
        DB::beginTransaction();
        try {
            $this->moneyless("{$who} GET /balances", $this->stock('GET', "/balances?{$branch}", [], $user))->assertJsonPath('data.sees_money', false)->assertJsonPath('data.balances.0.quantity', '37.731000');
            $this->moneyless("{$who} PUT /thresholds", $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [['ingredient_id' => $this->rice->id, 'min_quantity' => '40', 'unit' => 'kg']]], $user));
            $this->moneyless("{$who} GET /balances?low=1", $this->stock('GET', "/balances?{$branch}&low=1", [], $user))->assertJsonPath('meta.low_count', 1);

            // Write-offs: saved, replayed, refused, listed
            $key = (string) Str::uuid();
            $this->moneyless("{$who} POST /writeoffs (428)", $this->stock('POST', '/writeoffs', ['branch_id' => $this->branch->id, 'reason' => 'spoiled', 'lines' => [['ingredient_id' => $this->rice->id, 'quantity' => '2', 'unit' => 'kg']]], $user), 428);
            $saved = $this->moneyless("{$who} POST /writeoffs", $this->writeOff([[$this->rice, '2', 'kg']], 'expired', $user, [], $key), 201);
            $this->assertSame(['ingredient_id', 'name', 'base_unit', 'quantity'], array_keys($saved->json('data.writeoff.lines.0')));
            $this->assertArrayNotHasKey('total_amount', $saved->json('data.writeoff'));
            $this->moneyless("{$who} POST /writeoffs (replay)", $this->writeOff([[$this->rice, '2', 'kg']], 'expired', $user, [], $key))->assertJsonPath('data.replayed', true);
            $large = $this->moneyless("{$who} POST /writeoffs (large)", $this->writeOff([[$this->rice, '500', 'kg']], 'spoiled', $user), 422)->assertJsonPath('data.reason', 'large_writeoff');
            $this->assertSame([['index' => 0, 'name' => 'Guruch']], $large->json('data.lines'));
            $this->moneyless("{$who} POST /writeoffs (bad)", $this->writeOff([[$this->rice, '1', 'l']], 'other', $user), 422);
            $this->moneyless("{$who} GET /writeoffs", $this->stock('GET', "/writeoffs?{$branch}", [], $user))->assertJsonPath('data.sees_money', false);
            $this->moneyless("{$who} GET /waste", $this->stock('GET', "/waste?{$branch}", [], $user))->assertJsonPath('data.sees_money', false)->assertJsonPath('data.ingredients.0.quantity', '2.000000');
            $this->moneyless("{$who} GET /no-recipe", $this->stock('GET', "/no-recipe?{$branch}", [], $user))->assertJsonPath('data.sees_money', false)->assertJsonPath('data.dishes.0.quantity', '3.000');
            $this->moneyless("{$who} GET /movements", $this->stock('GET', "/movements?{$branch}", [], $user));

            if (!$approves) {
                return;
            }
            $this->moneyless("{$who} POST /writeoffs/{uuid}/void", $this->stock('POST', "/writeoffs/{$saved->json('data.writeoff.uuid')}/void", ['reason' => 'Xato'], $user))->assertJsonPath('data.already', false);
            $this->moneyless("{$who} POST /writeoffs/{uuid}/void (again)", $this->stock('POST', "/writeoffs/{$saved->json('data.writeoff.uuid')}/void", ['reason' => 'Xato'], $user))->assertJsonPath('data.already', true);

            // A count somebody else took: the review, the approval and the variance in quantities
            $this->later();
            $count = $this->submittedCount([[$this->rice, self::COUNTED, 'kg']], $this->counter(null, UserRole::HOSTESS));
            $this->moneyless("{$who} GET /counts", $this->stock('GET', "/counts?{$branch}", [], $user));
            $this->moneyless("{$who} GET /counts/{uuid}", $this->stock('GET', "/counts/{$count->uuid}", [], $user));
            $this->moneyless("{$who} GET review", $this->stock('GET', "/counts/{$count->uuid}/review", [], $user))->assertJsonPath('data.lines.0.expected', '37.731000')->assertJsonPath('data.lines.0.difference', '-1.231000');
            $this->moneyless("{$who} POST post", $this->stock('POST', "/counts/{$count->uuid}/post", [], $user))->assertJsonPath('data.count.differing_lines', 1);
            $this->moneyless("{$who} POST post (again)", $this->stock('POST', "/counts/{$count->uuid}/post", [], $user))->assertJsonPath('data.already', true);
            $variance = $this->moneyless("{$who} GET variance", $this->stock('GET', "/counts/{$count->uuid}/variance", [], $user))->assertJsonPath('data.sees_money', false)->assertJsonPath('data.rows.0.variance', '1.231000');
            $this->assertArrayNotHasKey('totals', $variance->json('data'));
            $this->moneyless("{$who} GET variance (earlier)", $this->stock('GET', "/counts/{$this->earlier->uuid}/variance", [], $user));
            $this->moneyless("{$who} GET review (posted)", $this->stock('GET', "/counts/{$count->uuid}/review", [], $user));
        } finally {
            DB::rollBack();
        }
    }

    public function test_nobody_without_a_cost_permission_and_a_managers_role_is_shown_so_m(): void
    {
        $this->assertFalse(app(PermissionService::class)->has($this->manager, Permission::COSTS_VIEW));
        $this->walkMoneyless('branch manager', $this->manager, true);
        $this->walkMoneyless('store-wide manager', $this->makeStaff(UserRole::MANAGER), true);

        // A floor role granted the stock pages, with cost rows that should never have been made
        foreach ([UserRole::COOK, UserRole::CASHIER] as $role) {
            $this->grant($role, Permission::STOCK_MANAGE);
            foreach (Permission::costReaders() as $permission) {
                $this->strayOverride($role, $permission);
            }
            $this->walkMoneyless("{$role->value} with stock.manage and cost rows", $this->makeStaff($role, $this->branch), false);
        }
        $this->assertGreaterThanOrEqual(2 * 22 + 2 * 12, count($this->scanned));
    }

    public function test_the_scans_find_the_figures_on_the_owners_answers(): void
    {
        $branch = "branch_id={$this->branch->id}";
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);
        $this->later();
        $count = $this->submittedCount([[$this->rice, self::COUNTED, 'kg']], $this->counter());
        $find = fn (TestResponse $response, string $pattern): string => implode(' ', $this->keysMatching($response->assertOk(), $pattern));

        foreach (['owner' => $this->owner, 'manager with costs.view' => $this->manager] as $who => $user) {
            // What the blind count hides is there for an approver
            $list = $this->stock('GET', "/counts?{$branch}", [], $user);
            $this->assertStringContainsString('differing_lines', $find($list, self::LEDGER_KEY), $who);
            $review = $this->stock('GET', "/counts/{$count->uuid}/review", [], $user);
            $this->assertStringContainsString('expected', $find($review, self::LEDGER_KEY), $who);
            $this->assertStringContainsString('difference', $find($review, self::LEDGER_KEY), $who);
            $this->assertStringContainsString(self::HELD, (string) $review->getContent(), $who);
            $this->assertStringContainsString(self::SHORT, (string) $review->getContent(), $who);

            // And the so'm for those who may see it
            $writeoffs = $this->stock('GET', "/writeoffs?{$branch}", [], $user)->assertJsonPath('data.sees_money', true);
            $this->assertStringContainsString('total_amount', $find($writeoffs, self::SOM_KEY), $who);
            $this->assertStringContainsString('24690.57', (string) $writeoffs->getContent(), $who);
            $waste = $this->stock('GET', "/waste?{$branch}", [], $user);
            $this->assertStringContainsString('ingredients_amount', $find($waste, self::SOM_KEY), $who);
            $this->assertStringContainsString('24690.57', (string) $waste->getContent(), $who);
            $this->stock('GET', "/no-recipe?{$branch}", [], $user)->assertOk()->assertJsonPath('data.dishes.0.revenue', '777000.00');
            $this->stock('GET', "/balances?{$branch}", [], $user)->assertOk()->assertJsonPath('data.balances.0.avg_cost', '12345.2862');
        }
        $this->stock('POST', "/counts/{$count->uuid}/post")->assertOk();
        $variance = $this->stock('GET', "/counts/{$count->uuid}/variance", [], $this->manager)->assertOk();
        $this->assertStringContainsString('variance_amount', implode(' ', $this->keysMatching($variance, self::SOM_KEY)));
        $variance->assertJsonPath('data.rows.0.variance_amount', '15197.05')->assertJsonPath('data.totals.shortage_amount', '15197.05');

        // The figures of this fixture are what the test says they are
        $this->assertSame(['36.500000', '12345.2862'], $this->held($this->rice));
    }
}
