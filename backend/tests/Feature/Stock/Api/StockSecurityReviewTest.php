<?php

namespace Tests\Feature\Stock\Api;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A2 security review: what somebody who enters receipts WITHOUT a cost permission (a cook granted stock.manage, a
 * manager without costs.view) can learn about, and do to, the owner's price of an ingredient.
 *
 * - B1: the `price_jump` guard compares their typing only with sums they typed themselves (a priced line of a live
 *   receipt), never with a figure that came from the owner's journal.
 * - S1: their receipt always moves the stock and the branch's average, but replaces the store's journal price only
 *   when it is within x3 of it (or the ingredient has no price yet); otherwise the price is held and the owner reads
 *   `price_held` in the audit log. The answer is the same either way.
 * - S1 (void): a voided receipt's price never stays the ingredient's price while an older legitimate one exists.
 */
class StockSecurityReviewTest extends TestCase
{
    use RefreshDatabase;
    use StockApiFixtures;

    /** The owner's price of a kilogram of meat: a figure the cook must never be able to find */
    private const J = '83917.4629';

    private Ingredient $meat;

    private Ingredient $rice;

    private Ingredient $oil;

    private User $cook;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', self::J);
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->oil = $this->ingredient("Yog'", 'l', '20000');
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $this->cook = $this->makeCook($this->branch);
        $this->assertFalse(app(\App\Domain\Pos\Stock\StockView::class)->seesMoney($this->cook));
    }

    private function price(Ingredient $ingredient): ?string
    {
        $row = $this->prices()->current($ingredient);

        return $row === null ? null : (string) $row->price;
    }

    /** What the request would answer, with nothing of it kept. */
    private function probe(string $amount, ?User $as = null): TestResponse
    {
        DB::beginTransaction();
        try {
            return $this->receive([[$this->meat, '1', 'kg', $amount]], $as ?? $this->cook);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * The shape of an answer: its keys, with every scalar replaced by its type.
     */
    private static function shape(mixed $node): mixed
    {
        return is_array($node) ? array_map(fn ($value) => self::shape($value), $node) : gettype($node);
    }

    private function receivedAudit(StockReceipt $receipt): AuditLog
    {
        return AuditLog::where('store_id', $this->store->id)->where('action', 'stock.received')->where('model_id', $receipt->id)->sole();
    }

    /** `stock:rebuild --check`: the balances and averages are exactly what the ledger replays to. */
    private function assertLedgerReplaysExactly(): void
    {
        $this->assertSame(0, $this->artisan('stock:rebuild', ['--store' => $this->store->id, '--check' => true])->run());
    }

    public function test_an_unpriced_line_teaches_a_cook_nothing_about_the_owners_price(): void
    {
        // The cook enters an opening balance: no sum. The ledger row adopts the journal price as its unit cost
        $opening = $this->received($this->receive([[$this->meat, '4', 'kg']], $this->cook));
        $this->assertSame(self::J, (string) StockMovement::where('source_type', 'receipt')->where('source_id', $opening->id)->sole()->unit_cost);

        // The reviewer's search: sums on both sides of J x3 and J / 3, and far beyond. None is compared with J, so
        // none is refused, and no answer carries a figure of it
        foreach (['0.01', '1', '27972', '27973', '83917', '251752', '251753', '5000000', '999999999'] as $amount) {
            $response = $this->probe($amount);
            $this->assertSame(201, $response->getStatusCode(), "{$amount}: {$response->getContent()}");
            // Without the uuids: their random digits may happen to hold a figure ("4629d2cb05f6")
            $said = (string) preg_replace('/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/', '', (string) $response->getContent());
            foreach (['83917', '4629', 'price', 'jump'] as $secret) {
                $this->assertStringNotContainsString($secret, $said, $amount);
            }
        }

        // The control: a cost reader IS told about the jump, with the figures
        $this->probe('1', $this->owner)->assertStatus(422)->assertJsonPath('data.reason', 'price_jump')->assertJsonPath('data.lines.0.current_price', self::J);
    }

    public function test_a_cook_is_compared_only_with_sums_of_their_own_live_receipts(): void
    {
        $own = $this->received($this->receive([[$this->meat, '1', 'kg', '50000']], $this->cook));
        // Their own typing is known to them: a slip against it is caught, without a figure
        $jump = $this->probe('9')->assertStatus(422)->assertJsonPath('data.reason', 'price_jump');
        $this->assertSame(['index', 'ingredient_id', 'name'], array_keys($jump->json('data.lines.0')));
        $this->probe('60000')->assertStatus(201);

        // Somebody else's sum is not theirs to be compared with
        $other = $this->makeCook($this->branch);
        $this->probe('9', $other)->assertStatus(201);

        // A voided receipt was a mistake: it is not what they "usually" pay
        $this->stock('POST', "/receipts/{$own->uuid}/void", ['reason' => 'Xato kiritilgan'], $this->cook)->assertOk();
        $this->probe('9')->assertStatus(201);
        $this->assertLedgerReplaysExactly();
    }

    public function test_a_cooks_absurd_price_moves_the_stock_but_is_held_back_from_the_journal(): void
    {
        $journal = IngredientPrice::count();
        $priceAudits = AuditLog::where('store_id', $this->store->id)->where('action', 'ingredient.price_changed')->count();

        // 10 kg of meat "for 10 so'm": one so'm a kilogram against the owner's 83 917
        $heldAnswer = $this->receive([[$this->meat, '10', 'kg', '10']], $this->cook);
        $held = $this->received($heldAnswer);

        // The stock and the branch's average follow what was typed (the owner's decision) ...
        $this->assertSame(['10.000000', '1.0000'], $this->held($this->meat));
        // ... the store's price does not: nothing written to the journal, nothing audited as a price change
        $this->assertSame([self::J, $journal], [$this->price($this->meat), IngredientPrice::count()]);
        $this->assertSame($priceAudits, AuditLog::where('store_id', $this->store->id)->where('action', 'ingredient.price_changed')->count());
        // The owner reads it in the audit log
        $this->assertTrue($this->receivedAudit($held)->payload_json['price_held'] ?? null);

        // A sum within x3 of the journal price does become the price, and is not marked
        $writtenAnswer = $this->receive([[$this->meat, '10', 'kg', '800000']], $this->cook, ['confirm' => true]);
        $written = $this->received($writtenAnswer);
        $current = $this->prices()->current($this->meat);
        $this->assertSame(['80000.0000', 'receipt', $this->cook->id], [(string) $current->price, $current->source, $current->created_by]);
        $this->assertArrayNotHasKey('price_held', $this->receivedAudit($written)->payload_json);

        // No oracle: the two answers have the same status, message and shape
        $this->assertSame($writtenAnswer->getStatusCode(), $heldAnswer->getStatusCode());
        $this->assertSame($writtenAnswer->json('message'), $heldAnswer->json('message'));
        $this->assertSame(self::shape($writtenAnswer->json()), self::shape($heldAnswer->json()));
        $this->assertStringNotContainsString('held', (string) $heldAnswer->getContent());

        // `confirm` is about their own typing; it does not open the journal
        $this->received($this->receive([[$this->meat, '10', 'kg', '9000000']], $this->cook, ['confirm' => true]));
        $this->assertSame('80000.0000', $this->price($this->meat));
        $this->assertLedgerReplaysExactly();
    }

    public function test_the_journal_takes_a_cooks_price_within_three_times_either_way(): void
    {
        // The journal price is 90 000: 30 000 and 270 000 are the last sums taken, one tiyin further is held
        foreach (['30000' => true, '29999.99' => false, '270000' => true, '270000.01' => false, '90000' => true] as $amount => $taken) {
            $ingredient = $this->ingredient("Masalliq {$amount}", 'kg', '90000');
            $receipt = $this->received($this->receive([[$ingredient, '1', 'kg', (string) $amount]], $this->cook));
            $this->assertSame($taken ? (string) \Brick\Math\BigDecimal::of((string) $amount)->toScale(4) : '90000.0000', $this->price($ingredient), (string) $amount);
            $this->assertSame(!$taken, $this->receivedAudit($receipt)->payload_json['price_held'] ?? false, (string) $amount);
            $this->assertSame(['1.000000', (string) \Brick\Math\BigDecimal::of((string) $amount)->toScale(4)], $this->held($ingredient), (string) $amount);
        }

        // A manager without a cost permission is held to the same rule
        $this->assertFalse(app(\App\Domain\Pos\Stock\StockView::class)->seesMoney($this->manager));
        $receipt = $this->received($this->receive([[$this->oil, '1', 'l', '5']], $this->manager));
        $this->assertSame('20000.0000', $this->price($this->oil));
        $this->assertTrue($this->receivedAudit($receipt)->payload_json['price_held'] ?? null);
        $this->assertLedgerReplaysExactly();
    }

    public function test_a_cooks_receipt_prices_an_ingredient_that_has_no_price_yet(): void
    {
        $this->assertNull($this->price($this->rice));
        $receipt = $this->received($this->receive([[$this->rice, '5', 'kg', '80000']], $this->cook));

        $current = $this->prices()->current($this->rice);
        $this->assertSame(['16000.0000', 'receipt', $this->cook->id], [(string) $current->price, $current->source, $current->created_by]);
        // Audited as a price change by the cook, and the receipt is not marked
        $audit = AuditLog::where('store_id', $this->store->id)->where('action', 'ingredient.price_changed')->where('model_id', $this->rice->id)->sole();
        $this->assertSame([$this->cook->id, '16000.0000'], [$audit->user_id, $audit->after['price'] ?? null]);
        $this->assertArrayNotHasKey('price_held', $this->receivedAudit($receipt)->payload_json);
    }

    public function test_the_owner_and_a_cost_reader_still_set_any_price(): void
    {
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);
        foreach ([[$this->owner, '9'], [$this->manager, '1']] as [$user, $amount]) {
            $this->receive([[$this->meat, '1', 'kg', $amount]], $user)->assertStatus(422)->assertJsonPath('data.reason', 'price_jump');
            $receipt = $this->received($this->receive([[$this->meat, '1', 'kg', $amount]], $user, ['confirm' => true]));
            $this->assertSame("{$amount}.0000", $this->price($this->meat));
            $this->assertArrayNotHasKey('price_held', $this->receivedAudit($receipt)->payload_json);
        }
    }

    public function test_voiding_receipts_in_any_order_never_leaves_a_voided_receipts_price(): void
    {
        $void = fn (StockReceipt $receipt) => $this->stock('POST', "/receipts/{$receipt->uuid}/void", ['reason' => 'Xato kiritilgan'])->assertOk();

        // Oldest first: the first void leaves the live receipt's price, the second goes back to the owner's own
        $first = $this->received($this->receive([[$this->meat, '10', 'kg', '900000']]));
        $second = $this->received($this->receive([[$this->meat, '10', 'kg', '1000000']]));
        $void($first);
        $this->assertSame('100000.0000', $this->price($this->meat));
        $void($second);
        $this->assertSame(self::J, $this->price($this->meat));

        // Newest first: back to the older receipt's while it is live, then to the owner's own
        $third = $this->received($this->receive([[$this->oil, '10', 'l', '210000']]));
        $fourth = $this->received($this->receive([[$this->oil, '10', 'l', '220000']]));
        $void($fourth);
        $this->assertSame('21000.0000', $this->price($this->oil));
        $void($third);
        $this->assertSame('20000.0000', $this->price($this->oil));
        $audit = AuditLog::where('store_id', $this->store->id)->where('action', 'stock.receipt_voided')->where('model_id', $third->id)->sole();
        $this->assertSame(["Yog'"], $audit->payload_json['prices_restored']);

        // A price set by hand after the receipt is the owner's word: a void leaves it alone
        $fifth = $this->received($this->receive([[$this->oil, '10', 'l', '230000']]));
        $this->prices()->set($this->oil, '25000');
        $void($fifth);
        $this->assertSame('25000.0000', $this->price($this->oil));

        // A cook's receipt whose price was held changes nothing when it is voided either
        $heldReceipt = $this->received($this->receive([[$this->oil, '10', 'l', '10']], $this->cook));
        $this->stock('POST', "/receipts/{$heldReceipt->uuid}/void", ['reason' => 'Xato kiritilgan'], $this->cook)->assertOk();
        $this->assertSame('25000.0000', $this->price($this->oil));
        $this->assertLedgerReplaysExactly();
    }

    public function test_a_receipt_locks_its_ingredients_in_id_order(): void
    {
        $eggs = $this->ingredient('Tuxum', 'piece');
        $this->assertGreaterThan($this->meat->id, $eggs->id);

        $locked = [];
        DB::listen(function (QueryExecuted $query) use (&$locked) {
            if (str_contains($query->sql, 'from "ingredients"') && str_contains($query->sql, 'for update')) {
                // where store_id = ? and id = ? (and the model's own store scope)
                $locked[] = (int) $query->bindings[1];
            }
        });
        // Typed in the opposite order of the ids (as IngredientPrices::setMany, which sorts: two writers never wait
        // for each other in a circle)
        $receipt = $this->received($this->receive([[$eggs, '30', 'piece', '42000'], [$this->oil, '2', 'l', '44000'], [$this->rice, '5', 'kg', '80000']]));
        $this->assertSame([$this->rice->id, $this->oil->id, $eggs->id], $locked);

        $locked = [];
        $this->stock('POST', "/receipts/{$receipt->uuid}/void", ['reason' => 'Xato kiritilgan'])->assertOk();
        $sorted = $locked;
        sort($sorted);
        $this->assertSame($sorted, $locked);
    }
}
