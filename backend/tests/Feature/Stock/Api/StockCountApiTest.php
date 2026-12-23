<?php

namespace Tests\Feature\Stock\Api;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 (design 3.1 and 4): the count over the API: open (idempotent, one open count per branch), type, submit, review,
 * send back, cancel and approve, with the answers the count pages read.
 */
class StockCountApiTest extends TestCase
{
    use RefreshDatabase;
    use StockControlApiFixtures;

    private Ingredient $rice;

    private Ingredient $oil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->rice = $this->ingredient('Guruch', 'kg', '12000');
        $this->oil = $this->ingredient("Yog'", 'l');
        $this->received($this->receive([[$this->rice, '50', 'kg', '500000']]));
    }

    public function test_opening_needs_a_key_answers_a_retry_and_keeps_one_open_count_per_branch(): void
    {
        $body = ['branch_id' => $this->branch->id, 'note' => 'Oy oxiri'];
        $this->stock('POST', '/counts', $body)->assertStatus(428)->assertJsonPath('data.reason', 'idempotency_key_required');
        $this->stock('POST', '/counts', $body, null, ['Idempotency-Key' => 'not-a-uuid'])->assertStatus(422)->assertJsonPath('data.reason', 'idempotency_key_invalid');
        $this->assertSame(0, StockCount::count());

        $key = (string) Str::uuid();
        $opened = $this->stock('POST', '/counts', $body, null, ['Idempotency-Key' => $key])->assertCreated()->assertJsonPath('data.replayed', false);
        $opened->assertJsonPath('data.count.status', 'draft')->assertJsonPath('data.count.status_label', 'Qoralama')->assertJsonPath('data.count.note', 'Oy oxiri')
            ->assertJsonPath('data.count.branch_id', $this->branch->id)->assertJsonPath('data.count.branch_name', 'Main Branch')
            ->assertJsonPath('data.count.lines_count', 0)->assertJsonPath('data.count.created_by', ['id' => $this->owner->id, 'name' => $this->owner->name])
            ->assertJsonPath('data.count.submitted_by', null)->assertJsonPath('data.count.counted_at', null);
        $uuid = $opened->json('data.count.uuid');

        // The same key again (also in the body, also in upper case): the first count, nothing written
        $this->stock('POST', '/counts', $body, null, ['Idempotency-Key' => strtoupper($key)])->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.count.uuid', $uuid);
        $this->stock('POST', '/counts', $body + ['idempotency_key' => $key])->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.count.uuid', $uuid);
        // Another key while it is open: the open count is named
        $this->openCount()->assertStatus(409)->assertJsonPath('data.reason', 'count_open')->assertJsonPath('data.uuid', $uuid)->assertJsonPath('data.status', 'draft');
        // The key of this branch's count does not open another branch's
        $this->stock('POST', '/counts', ['branch_id' => $this->otherBranch->id], null, ['Idempotency-Key' => $key])->assertStatus(409)->assertJsonPath('data.reason', 'idempotency_key_reused');
        // The other branch has its own
        $this->openCount(null, $this->otherBranch)->assertCreated();
        $this->assertSame(2, StockCount::count());
        $this->assertSame(2, AuditLog::where('action', 'stock.count_opened')->count());

        $list = $this->stock('GET', "/counts?branch_id={$this->branch->id}")->assertOk();
        $this->assertSame([$uuid], array_column($list->json('data.counts'), 'uuid'));
        $list->assertJsonPath('data.next_cursor', null)->assertJsonPath('meta.next_cursor', null)->assertJsonPath('data.branch_id', $this->branch->id);
    }

    public function test_typing_lines_saves_row_by_row_in_the_base_unit(): void
    {
        $uuid = (string) $this->openCount()->json('data.count.uuid');

        $detail = $this->stock('GET', "/counts/{$uuid}")->assertOk();
        $this->assertSame([], $detail->json('data.lines'));
        // The pick list: active raw ingredients with a base unit, by name; no balance on it
        $this->ingredient('Unitsiz', null);
        $this->ingredient('Eski', 'kg')->forceFill(['archived_at' => now()])->save();
        $this->assertSame(
            [['id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg'], ['id' => $this->oil->id, 'name' => "Yog'", 'base_unit' => 'l']],
            $this->stock('GET', "/counts/{$uuid}")->json('data.ingredients'),
        );

        $saved = $this->typeLines($uuid, [[$this->rice, '48500', 'g'], [$this->oil, '0', 'l']])->assertOk();
        $saved->assertJsonPath('data.count.lines_count', 2);
        $this->assertSame([
            ['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'quantity' => '48.500000'],
            ['ingredient_id' => $this->oil->id, 'name' => "Yog'", 'base_unit' => 'l', 'quantity' => '0.000000'],
        ], $saved->json('data.lines'));

        // One row again: the other stays; null takes a line out
        $this->typeLines($uuid, [[$this->rice, '47', 'kg']])->assertOk()->assertJsonPath('data.count.lines_count', 2);
        $this->typeLines($uuid, [[$this->oil, null, 'l']])->assertOk()->assertJsonPath('data.count.lines_count', 1);
        $this->assertSame([['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'quantity' => '47.000000']], $this->stock('GET', "/counts/{$uuid}")->json('data.lines'));

        // Refusals name the field
        $this->typeLines($uuid, [[$this->rice, '1', 'l']])->assertStatus(422)->assertJsonValidationErrors('lines.0.unit');
        $this->typeLines($uuid, [[$this->rice, '-1', 'kg']])->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');
        $this->typeLines($uuid, [[$this->rice, '100001', 'kg']])->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');
        $this->typeLines($uuid, [[$this->rice, '1', 'kg'], [$this->rice, '2', 'kg']])->assertStatus(422)->assertJsonValidationErrors('lines.1.ingredient_id');
        $this->stock('PUT', "/counts/{$uuid}/lines", ['lines' => []])->assertStatus(422)->assertJsonValidationErrors('lines');
        $foreign = $this->ingredient('Begona', 'kg', null, 'raw', $this->makeStore('Begona'));
        $this->typeLines($uuid, [[$foreign, '1', 'kg']])->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
        $this->assertSame(0, StockMovement::where('kind', 'adjust')->count());
    }

    public function test_submit_review_and_approval(): void
    {
        // A day after the fixture's stock-in, whatever today is
        $day = now()->addDays(2)->toDateString();
        Carbon::setTestNow("{$day} 08:00:00");
        $uuid = (string) $this->openCount($this->manager)->json('data.count.uuid');
        $this->stock('POST', "/counts/{$uuid}/submit", [], $this->manager)->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->typeLines($uuid, [[$this->rice, '48', 'kg'], [$this->oil, '3', 'l']], $this->manager)->assertOk();
        // Not submitted yet: nothing to review, nothing to approve
        $this->stock('GET', "/counts/{$uuid}/review")->assertStatus(409)->assertJsonPath('data.reason', 'count_changed')->assertJsonPath('data.status', 'draft');
        $this->stock('POST', "/counts/{$uuid}/post")->assertStatus(409)->assertJsonPath('data.reason', 'count_changed');
        $this->stock('GET', "/counts/{$uuid}/variance")->assertStatus(409)->assertJsonPath('data.reason', 'count_changed');

        Carbon::setTestNow("{$day} 09:00:00");
        $submitted = $this->stock('POST', "/counts/{$uuid}/submit", [], $this->manager)->assertOk();
        $submitted->assertJsonPath('data.count.status', 'submitted')->assertJsonPath('data.count.counted_at', "{$day}T09:00:00.000000Z")
            ->assertJsonPath('data.count.submitted_by.id', $this->manager->id)->assertJsonPath('data.count.differing_lines', null);
        // Again: as it is, the instant is not moved
        Carbon::setTestNow("{$day} 09:10:00");
        $this->stock('POST', "/counts/{$uuid}/submit", [], $this->manager)->assertOk()->assertJsonPath('data.count.counted_at', "{$day}T09:00:00.000000Z");
        $this->typeLines($uuid, [[$this->rice, '40', 'kg']], $this->manager)->assertStatus(409)->assertJsonPath('data.reason', 'count_changed');

        // After the count: a sale, a receipt and a write-off. They are not part of what the books held at 09:00
        $this->sell($this->rice, '2.5');
        $receipt = $this->received($this->receive([[$this->rice, '10', 'kg', '110000']]));
        $writeoff = $this->writtenOff($this->writeOff([[$this->rice, '1.5', 'kg']]));
        // A sale that happened before the count and arrives now is part of it
        $this->sell($this->rice, '1', Carbon::parse("{$day} 08:30:00"));

        $review = $this->stock('GET', "/counts/{$uuid}/review")->assertOk();
        $review->assertJsonPath('data.count.uuid', $uuid);
        $this->assertSame([
            ['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'counted' => '48.000000', 'expected' => '49.000000', 'difference' => '-1.000000', 'entered_by' => ['id' => $this->manager->id, 'name' => $this->manager->name]],
            ['ingredient_id' => $this->oil->id, 'name' => "Yog'", 'base_unit' => 'l', 'counted' => '3.000000', 'expected' => '0.000000', 'difference' => '3.000000', 'entered_by' => ['id' => $this->manager->id, 'name' => $this->manager->name]],
        ], $review->json('data.lines'));
        $this->assertSame([
            'receipts' => [['uuid' => (string) $receipt->uuid, 'occurred_at' => "{$day}T09:10:00.000000Z", 'lines' => [['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'quantity' => '10.000000']]]],
            'writeoffs' => [['uuid' => (string) $writeoff->uuid, 'occurred_at' => "{$day}T09:10:00.000000Z", 'lines' => [['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'quantity' => '1.500000']]]],
        ], $review->json('data.after_count'));
        // A review is quantities only, also for the owner
        $this->assertSame([], $this->keysMatching($review, self::SOM_KEY));
        $this->assertSame(0, StockMovement::where('kind', 'adjust')->count());

        // The manager who submitted it does not approve it; the owner does
        $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager)->assertStatus(403)->assertJsonPath('data.reason', 'own_count');
        $this->assertSame('submitted', StockCount::where('uuid', $uuid)->value('status')->value);
        Carbon::setTestNow("{$day} 09:30:00");
        $posted = $this->stock('POST', "/counts/{$uuid}/post")->assertOk()->assertJsonPath('data.already', false);
        $posted->assertJsonPath('data.count.status', 'posted')->assertJsonPath('data.count.posted_at', "{$day}T09:30:00.000000Z")
            ->assertJsonPath('data.count.posted_by.id', $this->owner->id)->assertJsonPath('data.count.differing_lines', 2);
        $this->stock('POST', "/counts/{$uuid}/post", [], null, ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.already', true);

        // 50 - 1 (late sale) - 1 (adjust) - 2.5 + 10 - 1.5 = 54; oil 0 + 3
        $this->assertSame('54.000000', $this->held($this->rice)[0]);
        $this->assertSame('3.000000', $this->held($this->oil)[0]);
        $rows = StockMovement::where('kind', 'adjust')->orderBy('id')->get();
        $this->assertSame([['-1.000000', "{$day} 09:00:00"], ['3.000000', "{$day} 09:00:00"]], $rows->map(fn (StockMovement $row) => [(string) $row->quantity, $row->occurred_at->format('Y-m-d H:i:s')])->all());

        // The ledger page names the count
        $movement = collect($this->stock('GET', "/movements?branch_id={$this->branch->id}&kind=adjust")->assertOk()->json('data.movements'))->firstWhere('ingredient_id', $this->rice->id);
        $this->assertSame(['adjust', 'Sanoq tuzatishi', 'count', $uuid, 'Sanoq'], [$movement['kind'], $movement['kind_label'], $movement['source_type'], $movement['source_uuid'], $movement['source_label']]);

        // The frozen review, and nothing more to change
        $this->assertSame('-1.000000', $this->stock('GET', "/counts/{$uuid}/review")->assertOk()->json('data.lines.0.difference'));
        foreach (['reopen', 'cancel'] as $action) {
            $this->stock('POST', "/counts/{$uuid}/{$action}", ['reason' => 'Kech'])->assertStatus(409)->assertJsonPath('data.reason', 'count_changed')->assertJsonPath('data.status', 'posted');
        }
        $this->stock('POST', "/counts/{$uuid}/submit")->assertStatus(409);
        $this->assertSame(['posted'], array_column($this->stock('GET', "/counts?branch_id={$this->branch->id}&status=posted")->json('data.counts'), 'status'));
        $this->assertSame([], $this->stock('GET', "/counts?branch_id={$this->branch->id}&status=draft")->json('data.counts'));
        $this->stock('GET', "/counts?branch_id={$this->branch->id}&status=open")->assertStatus(422)->assertJsonValidationErrors('status');
        // A new count may be opened now
        $this->openCount()->assertCreated();
        Carbon::setTestNow();
    }

    public function test_a_store_wide_manager_approves_what_another_manager_counted(): void
    {
        $count = $this->submittedCount([[$this->rice, '49', 'kg']], $this->manager);
        $second = $this->makeStaff(UserRole::MANAGER);
        $this->stock('POST', "/counts/{$count->uuid}/post", [], $second)->assertOk()->assertJsonPath('data.count.posted_by.id', $second->id);
        $this->assertSame('49.000000', $this->held($this->rice)[0]);
    }

    public function test_sending_back_and_cancelling(): void
    {
        $counter = $this->counter();
        $count = $this->submittedCount([[$this->rice, '48', 'kg']], $counter);
        $uuid = (string) $count->uuid;

        $this->stock('POST', "/counts/{$uuid}/reopen", [], $this->manager)->assertStatus(422)->assertJsonValidationErrors('reason');
        $reopened = $this->stock('POST', "/counts/{$uuid}/reopen", ['reason' => 'Yog\' sanalmagan'], $this->manager)->assertOk();
        $reopened->assertJsonPath('data.count.status', 'draft')->assertJsonPath('data.count.reopen_reason', 'Yog\' sanalmagan')
            ->assertJsonPath('data.count.counted_at', null)->assertJsonPath('data.count.submitted_by', null);
        $this->stock('POST', "/counts/{$uuid}/reopen", ['reason' => 'Yana'], $this->manager)->assertStatus(409)->assertJsonPath('data.reason', 'count_changed');
        // The counter sees why, fixes and sends again
        $this->stock('GET', "/counts/{$uuid}", [], $counter)->assertOk()->assertJsonPath('data.count.reopen_reason', 'Yog\' sanalmagan');
        $this->typeLines($uuid, [[$this->oil, '2', 'l']], $counter)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/submit", [], $counter)->assertOk()->assertJsonPath('data.count.reopen_reason', null);

        // A submitted count is the approver's to cancel, with a reason
        $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Xato'], $counter)->assertStatus(403)->assertJsonPath('data.reason', 'not_own_draft');
        $this->stock('POST', "/counts/{$uuid}/cancel", [], $this->manager)->assertStatus(422)->assertJsonValidationErrors('reason');
        $cancelled = $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Oshxona ochiq edi'], $this->manager)->assertOk();
        $cancelled->assertJsonPath('data.count.status', 'cancelled')->assertJsonPath('data.count.cancel_reason', 'Oshxona ochiq edi')->assertJsonPath('data.count.cancelled_by.id', $this->manager->id);
        $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Yana'], $this->manager)->assertOk()->assertJsonPath('data.count.cancel_reason', 'Oshxona ochiq edi');
        $this->stock('POST', "/counts/{$uuid}/post")->assertStatus(409)->assertJsonPath('data.reason', 'count_changed');
        $this->stock('GET', "/counts/{$uuid}/review")->assertStatus(409);

        // Somebody who only counts cancels a draft they opened themselves, nobody else's
        $own = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');
        $other = $this->counter(null, UserRole::WAITER);
        $this->stock('POST', "/counts/{$own}/cancel", ['reason' => 'Boshqasi'], $other)->assertStatus(404);
        $this->stock('POST', "/counts/{$own}/cancel", ['reason' => 'Adashib ochildi'], $counter)->assertOk()->assertJsonPath('data.count.status', 'cancelled');
        // A manager whose stock.adjust was taken away is a counter too
        $this->grant(UserRole::MANAGER, Permission::STOCK_ADJUST, false);
        $third = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');
        $this->stock('POST', "/counts/{$third}/cancel", ['reason' => 'Rahbar'], $this->manager)->assertStatus(404);
        $this->stock('POST', "/counts/{$third}/reopen", ['reason' => 'Rahbar'], $this->manager)->assertStatus(403);

        $this->assertSame(0, StockMovement::where('kind', 'adjust')->count());
        $this->assertSame(['stock.count_cancelled', 'stock.count_cancelled', 'stock.count_lines_changed', 'stock.count_lines_changed', 'stock.count_opened', 'stock.count_opened', 'stock.count_opened', 'stock.count_reopened', 'stock.count_submitted', 'stock.count_submitted'], AuditLog::where('action', 'like', 'stock.count_%')->orderBy('action')->pluck('action')->all());
    }

    public function test_somebody_who_only_counts_reaches_only_the_counts_they_opened(): void
    {
        $counter = $this->counter();
        $other = $this->counter(null, UserRole::WAITER);
        $query = "branch_id={$this->branch->id}";
        // An approved count of the manager's, an approved one of the counter's, and the other counter's open draft
        $managers = $this->postedCount([[$this->rice, '49', 'kg']], $this->manager);
        $own = $this->postedCount([[$this->rice, '48', 'kg']], $counter);
        $theirs = (string) $this->openCount($other)->assertCreated()->json('data.count.uuid');
        $this->typeLines($theirs, [[$this->rice, '47', 'kg']], $other)->assertOk();

        // The list: their own only, also by status and by cursor
        $this->assertSame([(string) $own->uuid], array_column($this->stock('GET', "/counts?{$query}", [], $counter)->assertOk()->json('data.counts'), 'uuid'));
        $this->assertSame([(string) $own->uuid], array_column($this->stock('GET', "/counts?{$query}&status=posted", [], $counter)->assertOk()->json('data.counts'), 'uuid'));
        $this->assertSame([], $this->stock('GET', "/counts?{$query}&status=draft", [], $counter)->assertOk()->json('data.counts'));
        $this->stock('GET', "/counts?{$query}&per_page=1", [], $counter)->assertOk()->assertJsonPath('data.next_cursor', null);
        $this->assertSame([$theirs], array_column($this->stock('GET', "/counts?{$query}", [], $other)->assertOk()->json('data.counts'), 'uuid'));

        // Anybody else's count answers exactly what a count that does not exist answers, on every route they reach
        $unknown = (string) Str::uuid();
        foreach ([(string) $managers->uuid, $theirs] as $foreign) {
            foreach ([['GET', '', []], ['PUT', '/lines', ['lines' => [['ingredient_id' => $this->rice->id, 'quantity' => '1', 'unit' => 'kg']]]], ['POST', '/submit', []], ['POST', '/cancel', ['reason' => 'Xato']]] as [$method, $path, $body]) {
                $missing = $this->stock($method, "/counts/{$unknown}{$path}", $body, $counter)->assertStatus(404);
                $this->assertSame($missing->json(), $this->stock($method, "/counts/{$foreign}{$path}", $body, $counter)->assertStatus(404)->json(), "{$method} {$path}");
            }
        }
        $this->assertSame(['draft', 1], [StockCount::where('uuid', $theirs)->value('status')->value, StockCount::where('uuid', $theirs)->firstOrFail()->lines()->count()]);
        $this->stock('GET', "/counts/{$own->uuid}", [], $counter)->assertOk()->assertJsonPath('data.lines.0.quantity', '48.000000');

        // Somebody else's count is open: a second one is refused without naming it; whoever opened it is told which
        $refused = $this->openCount($counter)->assertStatus(409);
        $this->assertSame(['reason' => 'count_open'], $refused->json('data'));
        $this->assertSame("Bu filialda ochiq sanoq bor. Uni menejer ochib ko'ra oladi.", $refused->json('message'));
        $this->openCount($other)->assertStatus(409)->assertJsonPath('data.uuid', $theirs)->assertJsonPath('data.status', 'draft');
        // An approver sees every count and is told which one is open
        foreach ([$this->owner, $this->manager] as $approver) {
            $this->assertSame([$theirs, (string) $own->uuid, (string) $managers->uuid], array_column($this->stock('GET', "/counts?{$query}", [], $approver)->assertOk()->json('data.counts'), 'uuid'));
            $this->stock('GET', "/counts/{$theirs}", [], $approver)->assertOk()->assertJsonPath('data.lines.0.quantity', '47.000000');
            $this->openCount($approver)->assertStatus(409)->assertJsonPath('data.uuid', $theirs);
        }
        // A manager without stock.adjust is a counter: the same rule
        $this->grant(UserRole::MANAGER, Permission::STOCK_ADJUST, false);
        $this->assertSame([(string) $managers->uuid], array_column($this->stock('GET', "/counts?{$query}", [], $this->manager)->assertOk()->json('data.counts'), 'uuid'));
        $this->stock('GET', "/counts/{$own->uuid}", [], $this->manager)->assertStatus(404);
        $this->assertSame(['reason' => 'count_open'], $this->openCount($this->manager)->assertStatus(409)->json('data'));
    }

    public function test_the_list_pages_by_cursor(): void
    {
        foreach ([1, 2, 3] as $n) {
            $uuid = (string) $this->openCount()->assertCreated()->json('data.count.uuid');
            $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => "Sinov {$n}"])->assertOk();
        }
        $first = $this->stock('GET', "/counts?branch_id={$this->branch->id}&per_page=2")->assertOk();
        $this->assertCount(2, $first->json('data.counts'));
        $this->assertSame(['Sinov 3', 'Sinov 2'], array_column($first->json('data.counts'), 'cancel_reason'));
        $cursor = $first->json('data.next_cursor');
        $this->assertNotNull($cursor);
        $this->assertSame($cursor, $first->json('meta.next_cursor'));
        $rest = $this->stock('GET', "/counts?branch_id={$this->branch->id}&per_page=2&cursor={$cursor}")->assertOk();
        $this->assertSame(['Sinov 1'], array_column($rest->json('data.counts'), 'cancel_reason'));
        $rest->assertJsonPath('data.next_cursor', null);
    }
}
