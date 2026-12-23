<?php

namespace Tests\Feature\Stock\Api;

use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\MenuBatch;
use App\Models\MenuBatchWriteOff;
use App\Models\StockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Wave R (pilot readiness) over the API: the "qisman" marks of the write-offs and of the qozon section of the waste
 * report, and who may send a draft count in (the opener and the owner; 403 `not_own_draft` for another approver,
 * 404 for a counter who did not open it).
 */
class StockControlPilotReviewApiTest extends TestCase
{
    use RefreshDatabase;
    use StockControlApiFixtures;

    private Ingredient $rice;

    private Ingredient $meat;

    private Ingredient $oil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->meat = $this->ingredient("Go'sht", 'kg');
        // No price until it is bought
        $this->oil = $this->ingredient("Yog'", 'l');
        // 20 kg of rice for 300 000 (15 000 a kg), 10 kg of meat for 900 000 (90 000 a kg)
        $this->received($this->receive([[$this->rice, '20', 'kg', '300000'], [$this->meat, '10', 'kg', '900000']]));
    }

    public function test_a_write_off_says_when_its_total_is_the_priced_part_only(): void
    {
        $mixed = $this->writeOff([[$this->meat, '1', 'kg'], [$this->oil, '1', 'l']])->assertCreated();
        $mixed->assertJsonPath('data.writeoff.total_amount', '90000.00')->assertJsonPath('data.writeoff.total_amount_partial', true);
        $this->writeOff([[$this->rice, '2', 'kg']])->assertCreated()
            ->assertJsonPath('data.writeoff.total_amount', '30000.00')->assertJsonPath('data.writeoff.total_amount_partial', false);

        $list = $this->stock('GET', "/writeoffs?branch_id={$this->branch->id}")->assertOk()->assertJsonPath('data.sees_money', true);
        $this->assertSame([['30000.00', false], ['90000.00', true]], array_map(fn (array $row) => [$row['total_amount'], $row['total_amount_partial']], $list->json('data.writeoffs')));
        // Voiding answers the write-off with the same mark
        $this->stock('POST', '/writeoffs/' . $mixed->json('data.writeoff.uuid') . '/void', ['reason' => 'Xato'])->assertOk()->assertJsonPath('data.writeoff.total_amount_partial', true);

        // Without a cost permission: neither the figure nor the mark
        $plain = $this->stock('GET', "/writeoffs?branch_id={$this->branch->id}", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', false);
        foreach ($plain->json('data.writeoffs') as $row) {
            $this->assertArrayNotHasKey('total_amount', $row);
            $this->assertArrayNotHasKey('total_amount_partial', $row);
        }
    }

    public function test_the_qozon_section_says_when_a_figure_lacks_a_write_off_that_could_not_be_costed(): void
    {
        $day = now()->addDays(2)->toDateString();
        $qozon = fn (): MenuBatch => MenuBatch::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $this->variant->product_id, 'product_variant_id' => $this->variant->id,
            'quantity_produced' => '40', 'quantity_left' => '10', 'started_at' => now(), 'closed_at' => now(),
        ]);
        $takeOff = function (MenuBatch $batch, string $quantity, string $reason) use ($day): void {
            MenuBatchWriteOff::create([
                'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'menu_batch_id' => $batch->id, 'product_id' => $batch->product_id,
                'product_variant_id' => $batch->product_variant_id, 'quantity' => $quantity, 'unit' => 'piece', 'reason' => $reason, 'business_date' => $day,
            ]);
        };

        // The first qozon is cooked before the dish has a recipe; the recipe written after it uses oil, which has no
        // price yet: what was taken off this qozon cannot be costed
        Carbon::setTestNow("{$day} 09:00:00");
        $first = $qozon();
        $takeOff($first, '2', 'spoiled');
        Carbon::setTestNow("{$day} 09:10:00");
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->rice, 300, 'g'], [$this->oil, 100, 'ml']]);
        // Oil is bought (20 000 a litre); the second qozon costs 0.3 x 15 000 + 0.1 x 20 000 = 6 500 a portion
        Carbon::setTestNow("{$day} 09:20:00");
        $this->received($this->receive([[$this->oil, '5', 'l', '100000']]));
        Carbon::setTestNow("{$day} 09:30:00");
        $second = $qozon();
        $takeOff($second, '1', 'spoiled');
        $takeOff($second, '4', 'unsold');

        $report = $this->stock('GET', "/waste?branch_id={$this->branch->id}&from={$day}&to={$day}")->assertOk();
        $rows = collect($report->json('data.dishes'))->keyBy('reason');
        // Three portions spoiled, one of them worth 6 500: a part of the truth, and it says so
        $this->assertSame(['3.000', '6500.00', true], [$rows['spoiled']['quantity'], $rows['spoiled']['amount'], $rows['spoiled']['amount_partial']]);
        $this->assertSame(['4.000', '26000.00', false], [$rows['unsold']['quantity'], $rows['unsold']['amount'], $rows['unsold']['amount_partial']]);
        // Each total on its own
        $this->assertSame(['6500.00', true, '26000.00', false], [
            $report->json('data.dishes_amount'), $report->json('data.dishes_amount_partial'), $report->json('data.unsold_amount'), $report->json('data.unsold_amount_partial'),
        ]);

        // The other way round: only the leftovers lack something
        $next = Carbon::parse($day)->addDay()->toDateString();
        MenuBatchWriteOff::query()->update(['business_date' => $next]);
        MenuBatchWriteOff::where('menu_batch_id', $first->id)->update(['reason' => 'unsold']);
        $report = $this->stock('GET', "/waste?branch_id={$this->branch->id}&from={$next}&to={$next}")->assertOk();
        $rows = collect($report->json('data.dishes'))->keyBy('reason');
        $this->assertSame(['6500.00', false], [$rows['spoiled']['amount'], $rows['spoiled']['amount_partial']]);
        $this->assertSame(['6.000', '26000.00', true], [$rows['unsold']['quantity'], $rows['unsold']['amount'], $rows['unsold']['amount_partial']]);
        $this->assertSame([false, true], [$report->json('data.dishes_amount_partial'), $report->json('data.unsold_amount_partial')]);

        // An empty period: nothing is missing from nothing
        $empty = $this->stock('GET', "/waste?branch_id={$this->branch->id}&from={$day}&to={$day}")->assertOk();
        $this->assertSame(['0.00', false, '0.00', false], [
            $empty->json('data.dishes_amount'), $empty->json('data.dishes_amount_partial'), $empty->json('data.unsold_amount'), $empty->json('data.unsold_amount_partial'),
        ]);

        // Without a cost permission: no so'm key, the marks included
        $plain = $this->stock('GET', "/waste?branch_id={$this->branch->id}&from={$next}&to={$next}", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', false);
        $this->assertSame(['branch_id', 'sees_money', 'from', 'to', 'ingredients', 'dishes'], array_keys($plain->json('data')));
        foreach ($plain->json('data.dishes') as $row) {
            $this->assertSame(['product_id', 'product_variant_id', 'product_name', 'variant_name', 'reason', 'reason_label', 'quantity', 'unit'], array_keys($row));
        }
    }

    public function test_an_approver_who_did_not_open_a_draft_cannot_send_it_in(): void
    {
        $counter = $this->counter();
        $uuid = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$this->rice, '19', 'kg']], $counter)->assertOk();

        // The manager approves counts, but this draft is the counter's work in progress
        $this->stock('POST', "/counts/{$uuid}/submit", [], $this->manager)->assertStatus(403)->assertJsonPath('data.reason', 'not_own_draft');
        $count = StockCount::where('uuid', $uuid)->firstOrFail();
        $this->assertSame(['draft', null, null], [$count->status->value, $count->submitted_by, $count->counted_at]);
        $this->assertSame(0, AuditLog::where('action', 'stock.count_submitted')->count());
        // The counter goes on typing
        $this->typeLines($uuid, [[$this->meat, '9.5', 'kg']], $counter)->assertOk();

        // Another counter is told nothing of it, as before
        $stranger = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->stock('POST', "/counts/{$uuid}/submit", [], $stranger)->assertStatus(404);

        // The opener sends it in; the manager, who had no hand in it, approves
        $this->stock('POST', "/counts/{$uuid}/submit", [], $counter)->assertOk()->assertJsonPath('data.count.submitted_by.id', $counter->id);
        // Pressed again by the manager on a stale page: the count as it is, nothing written
        $this->stock('POST', "/counts/{$uuid}/submit", [], $this->manager)->assertOk()->assertJsonPath('data.count.status', 'submitted')->assertJsonPath('data.count.submitted_by.id', $counter->id);
        $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager)->assertOk()->assertJsonPath('data.already', false);

        // The owner sends in anybody's draft, and approves it alone
        $uuid = (string) $this->openCount($this->manager)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$this->rice, '18', 'kg']], $this->manager)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/submit")->assertOk()->assertJsonPath('data.count.submitted_by.id', $this->owner->id);
        $this->stock('POST', "/counts/{$uuid}/post")->assertOk();
    }
}
