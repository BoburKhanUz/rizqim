<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 security review (count): nobody but the owner approves figures they had a hand in.
 *
 * - B1: only the count's opener and the owner type or remove lines; an approver who did not open it corrects by
 *   sending it back with a reason. Whoever opened, sent in or typed a line of a count (a line removed since
 *   included) does not approve it. Every change of a line is audited with old and new. The review names who
 *   entered each line.
 * - S2: a stray stock.adjust row on a floor role opens no count page.
 * - N1: the key of somebody else's count, retried by a caller who may not read it, names nothing.
 * - N2: cancelling one's own draft twice answers the cancelled count.
 */
class StockCountSecurityReviewTest extends TestCase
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

    /** @return array<int, string> typed quantity by ingredient id */
    private function typed(string $uuid): array
    {
        return StockCountLine::where('count_id', StockCount::where('uuid', $uuid)->value('id'))->orderBy('ingredient_id')
            ->pluck('counted_quantity', 'ingredient_id')->map(fn ($quantity) => (string) $quantity)->all();
    }

    private function assertNothingPosted(string $uuid): void
    {
        $this->assertSame('submitted', StockCount::where('uuid', $uuid)->firstOrFail()->status->value);
        $this->assertSame(0, StockMovement::where('kind', 'adjust')->count());
        $this->assertSame('50.000000', $this->held($this->rice)[0]);
    }

    /** Repro 1: the manager rewrites a counter's figures (in the draft, or after sending it back) and approves them. */
    public function test_an_approver_who_did_not_open_the_count_cannot_rewrite_its_lines_and_approve_them(): void
    {
        $counter = $this->counter();
        $uuid = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$this->rice, '50', 'kg'], [$this->oil, '2', 'l']], $counter)->assertOk();

        // In the draft: neither a new figure nor a removal
        $this->typeLines($uuid, [[$this->rice, '30', 'kg']], $this->manager)->assertStatus(403)->assertJsonPath('data.reason', 'not_own_draft');
        $this->typeLines($uuid, [[$this->oil, null, 'l']], $this->manager)->assertStatus(403)->assertJsonPath('data.reason', 'not_own_draft');
        $this->assertSame([$this->rice->id => '50.000000', $this->oil->id => '2.000000'], $this->typed($uuid));

        // Sent in, sent back by the manager with a reason: still not theirs to type
        $this->stock('POST', "/counts/{$uuid}/submit", [], $counter)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/reopen", ['reason' => 'Guruchni qayta sanang'], $this->manager)->assertOk();
        $this->typeLines($uuid, [[$this->rice, '30', 'kg']], $this->manager)->assertStatus(403)->assertJsonPath('data.reason', 'not_own_draft');
        $this->assertSame('50.000000', $this->typed($uuid)[$this->rice->id]);
        $this->assertSame(0, StockCountLine::where('entered_by', $this->manager->id)->count());

        // Another counter is told nothing of it (404, as before); the opener and the owner type
        $stranger = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->typeLines($uuid, [[$this->rice, '30', 'kg']], $stranger)->assertStatus(404);
        $this->typeLines($uuid, [[$this->rice, '49', 'kg']], $counter)->assertOk();
        $this->typeLines($uuid, [[$this->oil, '3', 'l']], $this->owner)->assertOk();
        $this->assertSame([$this->rice->id => '49.000000', $this->oil->id => '3.000000'], $this->typed($uuid));

        // The manager approves what others typed
        $this->stock('POST', "/counts/{$uuid}/submit", [], $counter)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager)->assertOk()->assertJsonPath('data.already', false);
        $this->assertSame('49.000000', $this->held($this->rice)[0]);
    }

    /**
     * Repro 2: the manager opens and types the count, somebody else presses "send", the manager approves. Since wave R
     * another manager cannot send it in at all (403 `not_own_draft`); the owner can, and the opener still does not
     * approve.
     */
    public function test_a_manager_does_not_approve_a_count_they_opened_and_typed_when_somebody_else_sent_it_in(): void
    {
        $second = $this->makeStaff(UserRole::MANAGER);
        $uuid = (string) $this->openCount($this->manager)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$this->rice, '30', 'kg']], $this->manager)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/submit", [], $second)->assertStatus(403)->assertJsonPath('data.reason', 'not_own_draft');
        $this->stock('POST', "/counts/{$uuid}/submit", [], $this->owner)->assertOk()->assertJsonPath('data.count.submitted_by.id', $this->owner->id);

        $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager)->assertStatus(403)->assertJsonPath('data.reason', 'own_count');
        $this->assertNothingPosted($uuid);

        // Somebody who had no hand in it, or the owner, does
        $this->stock('POST', "/counts/{$uuid}/post", [], $second)->assertOk()->assertJsonPath('data.already', false);
        $this->assertSame('30.000000', $this->held($this->rice)[0]);
    }

    /** Repro 3: a hand in a line is remembered, also when the line was replaced or removed since. */
    public function test_whoever_typed_a_line_even_one_removed_since_does_not_approve(): void
    {
        $counter = $this->counter();
        $counts = app(StockCounts::class);
        $refused = function (StockCount $count): void {
            try {
                app(StockCounts::class)->post($count, $this->manager);
                $this->fail('The manager approved a count they had typed into.');
            } catch (PosActionException $e) {
                $this->assertSame(['own_count', 403], [$e->reason, $e->status]);
            }
        };

        // A line that carries the manager's name (however it got there): not theirs to approve
        $count = $this->submittedCount([[$this->rice, '30', 'kg'], [$this->oil, '2', 'l']], $counter);
        StockCountLine::where('count_id', $count->id)->where('ingredient_id', $this->oil->id)->update(['entered_by' => $this->manager->id]);
        $refused($count);
        $this->assertNothingPosted((string) $count->uuid);
        $this->stock('POST', "/counts/{$count->uuid}/cancel", ['reason' => 'Qayta'])->assertOk();

        // Typed while they were the owner, the line removed since, the count sent in by the counter
        $uuid = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$this->rice, '30', 'kg']], $counter)->assertOk();
        $this->manager->forceFill(['role' => UserRole::OWNER])->save();
        $this->typeLines($uuid, [[$this->oil, '9', 'l']], $this->manager)->assertOk();
        $this->typeLines($uuid, [[$this->oil, null, 'l']], $this->manager)->assertOk();
        $this->manager->forceFill(['role' => UserRole::MANAGER])->save();
        $this->stock('POST', "/counts/{$uuid}/submit", [], $counter)->assertOk();
        $count = StockCount::where('uuid', $uuid)->firstOrFail();
        $this->assertSame([$counter->id], StockCountLine::where('count_id', $count->id)->pluck('entered_by')->all());
        $refused($count);
        $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager->refresh())->assertStatus(403)->assertJsonPath('data.reason', 'own_count');
        $this->assertNothingPosted($uuid);

        // The owner approves alone, whatever they typed
        $this->assertFalse($counts->post($count, $this->owner)['already']);
    }

    public function test_every_change_of_a_line_is_audited_with_old_and_new_and_nothing_else_is(): void
    {
        $counter = $this->counter();
        $uuid = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');
        $logged = fn () => AuditLog::where('action', 'stock.count_lines_changed')->orderBy('id')->get();

        $this->typeLines($uuid, [[$this->rice, '50', 'kg'], [$this->oil, '2', 'l']], $counter)->assertOk();
        // The same figures again (the page saves row by row), in another unit too: nothing changed, nothing logged
        $this->typeLines($uuid, [[$this->rice, '50000', 'g']], $counter)->assertOk();
        // Removing a line that is not there
        $third = $this->ingredient('Un', 'kg');
        $this->typeLines($uuid, [[$third, null, 'kg']], $counter)->assertOk();
        $this->assertCount(1, $logged());
        // The owner changes one and removes the other
        $this->typeLines($uuid, [[$this->rice, '48.5', 'kg'], [$this->oil, null, 'l']], $this->owner)->assertOk();

        $rows = $logged();
        $this->assertCount(2, $rows);
        $this->assertSame([$counter->id, $this->owner->id], $rows->pluck('user_id')->all());
        $this->assertSame([$this->store->id, $this->branch->id], [$rows[0]->store_id, $rows[0]->branch_id]);
        $this->assertSame($uuid, $rows[0]->payload_json['count']);
        $this->assertSame([
            ['ingredient_id' => $this->rice->id, 'ingredient' => 'Guruch', 'unit' => 'kg', 'old' => null, 'new' => '50.000000'],
            ['ingredient_id' => $this->oil->id, 'ingredient' => "Yog'", 'unit' => 'l', 'old' => null, 'new' => '2.000000'],
        ], $rows[0]->payload_json['lines']);
        $this->assertSame([
            ['ingredient_id' => $this->rice->id, 'ingredient' => 'Guruch', 'unit' => 'kg', 'old' => '50.000000', 'new' => '48.500000'],
            ['ingredient_id' => $this->oil->id, 'ingredient' => "Yog'", 'unit' => 'l', 'old' => '2.000000', 'new' => null],
        ], $rows[1]->payload_json['lines']);
        $this->assertSame(2, $rows[1]->payload_json['changed']);

        // A refused edit logs nothing
        $this->typeLines($uuid, [[$this->rice, '1', 'kg']], $this->manager)->assertStatus(403);
        $this->assertCount(2, $logged());
    }

    public function test_the_review_names_who_entered_each_line_and_only_the_review_does(): void
    {
        $counter = $this->counter();
        $uuid = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$this->rice, '48', 'kg'], [$this->oil, '3', 'l']], $counter)->assertOk();
        $this->typeLines($uuid, [[$this->oil, '4', 'l']], $this->owner)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/submit", [], $counter)->assertOk();

        $review = $this->stock('GET', "/counts/{$uuid}/review", [], $this->manager)->assertOk();
        $this->assertSame(
            [['Guruch', ['id' => $counter->id, 'name' => $counter->name]], ["Yog'", ['id' => $this->owner->id, 'name' => $this->owner->name]]],
            array_map(fn (array $line) => [$line['name'], $line['entered_by']], $review->json('data.lines')),
        );
        // The entry page carries no such key, for the counter or anybody
        foreach ([$counter, $this->owner] as $user) {
            $this->assertSame([], $this->keysMatching($this->stock('GET', "/counts/{$uuid}", [], $user)->assertOk(), '/^entered_by$/'));
        }
        // Frozen with the count
        $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager)->assertOk();
        $this->assertSame($counter->id, $this->stock('GET', "/counts/{$uuid}/review")->assertOk()->json('data.lines.0.entered_by.id'));
    }

    /** S2 */
    public function test_a_stray_stock_adjust_row_on_a_floor_role_opens_no_count_page(): void
    {
        $count = $this->submittedCount([[$this->rice, '48', 'kg']], $this->manager);
        $this->stock('POST', "/counts/{$count->uuid}/cancel", ['reason' => 'Qayta'])->assertOk();

        foreach ([UserRole::COOK, UserRole::CASHIER] as $role) {
            $this->strayOverride($role, Permission::STOCK_ADJUST);
            foreach ([$this->makeStaff($role, $this->branch), $this->makeStaff($role)] as $user) {
                $who = $role->value . ($user->branch_id === null ? ' (store-wide)' : '');
                $this->assertSame(403, $this->stock('GET', "/counts?branch_id={$this->branch->id}", [], $user)->getStatusCode(), "{$who} list");
                $this->assertSame(403, $this->openCount($user)->getStatusCode(), "{$who} open");
                $this->assertContains($this->stock('GET', "/counts/{$count->uuid}", [], $user)->getStatusCode(), [403, 404], "{$who} show");
                $this->assertSame(0, StockCount::where('created_by', $user->id)->count(), $who);

                // With stock.count they count, blind, like anybody
            }
            $this->grant($role, Permission::STOCK_COUNT);
            $user = $this->makeStaff($role, $this->branch);
            $opened = $this->openCount($user)->assertCreated();
            $this->assertSame([], $this->keysMatching($opened, self::LEDGER_KEY));
            $this->stock('POST', '/counts/' . $opened->json('data.count.uuid') . '/cancel', ['reason' => 'Sinov'], $user)->assertOk();
            $this->grant($role, Permission::STOCK_COUNT, false);
        }
    }

    /** N1 */
    public function test_the_key_of_somebody_elses_count_names_nothing_to_a_caller_who_may_not_read_it(): void
    {
        $key = (string) Str::uuid();
        $uuid = (string) $this->openCount($this->manager, null, $key)->assertCreated()->json('data.count.uuid');
        $counter = $this->counter();

        $replay = $this->openCount($counter, null, $key)->assertStatus(409)->assertJsonPath('data.reason', 'count_open');
        $this->assertSame(['reason'], array_keys((array) $replay->json('data')));
        $this->assertStringNotContainsString($uuid, (string) $replay->getContent());
        // Exactly what any other key answers them while the branch has an open count
        $other = $this->openCount($counter)->assertStatus(409);
        $this->assertSame($other->json(), $replay->json());

        // The opener and an approver are answered the count
        $this->openCount($this->manager, null, $key)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.count.uuid', $uuid);
        $this->openCount($this->owner, null, $key)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.count.uuid', $uuid);
        // And the counter their own
        $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Qayta'])->assertOk();
        $mine = (string) Str::uuid();
        $own = (string) $this->openCount($counter, null, $mine)->assertCreated()->json('data.count.uuid');
        $this->openCount($counter, null, $mine)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.count.uuid', $own);
        $this->assertSame(2, StockCount::count());
    }

    /** N2 */
    public function test_cancelling_ones_own_draft_twice_answers_the_cancelled_count(): void
    {
        $counter = $this->counter();
        $uuid = (string) $this->openCount($counter)->assertCreated()->json('data.count.uuid');

        $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Xato ochildi'], $counter)->assertOk()->assertJsonPath('data.count.status', 'cancelled');
        $again = $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'Yana'], $counter)->assertOk();
        $again->assertJsonPath('data.count.status', 'cancelled')->assertJsonPath('data.count.cancel_reason', 'Xato ochildi')->assertJsonPath('data.count.cancelled_by.id', $counter->id);
        $this->assertSame([], $this->keysMatching($again, self::LEDGER_KEY));
        $this->assertSame(1, AuditLog::where('action', 'stock.count_cancelled')->count());

        // Their submitted count is still the approver's to cancel
        $count = $this->submittedCount([[$this->rice, '48', 'kg']], $counter);
        $this->stock('POST', "/counts/{$count->uuid}/cancel", ['reason' => 'Xato'], $counter)->assertStatus(403)->assertJsonPath('data.reason', 'not_own_draft');
    }
}
