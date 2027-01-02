<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentContractState;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use App\Models\User;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/** What PostgreSQL itself holds of the agents' pay, whatever the code above it does: what is written stays, and adds up. */
class AgentPaySchemaTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use RefreshDatabase;

    private const TABLES = ['agent_contracts', 'agent_pay_terms', 'agent_payout_lists', 'agent_payouts', 'agent_disputes', 'agent_entries'];

    private Agent $agent;

    private AgentPlace $place;

    private AgentContract $contract;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->agent = $this->makeAgent();
        $this->place = $this->makePlace($this->agent);
        $this->contract = $this->makeContract($this->agent);
        $this->second = User::factory()->create(['name' => 'Ikkinchi odam']);
    }

    /** Refused by a check or a trigger (23514) or a unique index (23505), and the test's own transaction lives on. */
    private function refused(callable $write, string $what, string $state = '23514'): void
    {
        try {
            DB::transaction($write);
        } catch (QueryException $e) {
            $this->assertSame($state, (string) $e->getCode(), $what . ': ' . $e->getMessage());

            return;
        }
        $this->fail("written: {$what}");
    }

    private function share(string $amount = '1111.00', array $with = []): \App\Domain\Agents\Pay\Models\AgentEntry
    {
        return $this->makeEntry($this->contract, AgentEntryKind::SHARE, $amount, '2027-01-11', $this->place, $with);
    }

    public function test_a_contract_has_a_kind_days_that_follow_each_other_and_one_without_an_end(): void
    {
        $this->refused(fn () => DB::table('agent_contracts')->where('id', $this->contract->id)->update(['kind' => 'nobody']), 'kind');
        $this->refused(fn () => $this->makeContract($this->makeAgent(), ['ends_on' => '2026-12-30']), 'ends before the day before it begins');
        $this->refused(fn () => $this->makeContract($this->agent, ['starts_on' => '2027-03-01']), 'two without an end', '23505');
        $cancelled = $this->makeContract($this->agent, ['ends_on' => '2026-12-31']);
        $this->assertSame([AgentContractState::CANCELLED, false], [$cancelled->state('2027-01-01'), $cancelled->covers('2027-01-01')]);
        $ended = $this->makeContract($this->agent, ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        $this->assertSame([false, true, true, false], array_map($ended->covers(...), ['2026-10-31', '2026-11-01', '2026-11-30', '2026-12-01']));
        $this->assertSame([AgentContractState::AHEAD, AgentContractState::RUNNING, AgentContractState::ENDED], array_map($ended->state(...), ['2026-10-31', '2026-11-30', '2026-12-01']));
        $this->assertSame([false, true, true], array_map($this->contract->covers(...), ['2026-12-31', '2027-01-01', '2099-01-01']));
    }

    public function test_a_term_of_the_pay_is_only_added(): void
    {
        $term = AgentPayTerm::query()->create(['key' => 'opening_sum', 'value' => '7777', 'from_month' => '2027-02-01', 'created_by' => $this->office->id]);
        $this->refused(fn () => AgentPayTerm::query()->create(['key' => 'opening_sum', 'value' => '8888', 'from_month' => '2027-02-02']), 'from the middle of a month');
        $this->refused(fn () => $term->update(['value' => '8888']), 'changed');
        $this->refused(fn () => $term->delete(), 'deleted');
        $this->assertSame('7777', $term->fresh()?->value);
    }

    public function test_an_entry_is_of_its_kind_whole_and_there_once(): void
    {
        $entry = $this->share();
        $this->refused(fn () => $this->share('0.00'), 'nothing');
        $this->refused(fn () => $this->share('11.50'), 'tiyin');
        $this->refused(fn () => $this->share(with: ['order_id' => null]), 'a share of no order');
        $this->refused(fn () => $this->share(with: ['place_id' => null]), 'a share of no place');
        $this->refused(fn () => $this->share(with: ['percent' => null]), 'a share without its percent');
        $this->refused(fn () => $this->share(with: ['counts_to' => '2027-01-02']), 'counted to the middle of a month');
        $this->refused(fn () => $this->share(with: ['created_by' => $this->office->id]), 'a share somebody wrote');
        $this->refused(fn () => $this->share(with: ['reason' => 'Sinov']), 'a share with a reason');
        $this->refused(fn () => $this->makeEntry($this->contract, AgentEntryKind::OPENING, '1111', '2027-01-11'), 'an opening of no place');
        $this->refused(fn () => $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '1111', '2027-01-11', with: ['reason' => null]), 'a correction without a reason');
        $this->refused(fn () => $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '1111', '2027-01-11', with: ['created_by' => null]), 'a correction of nobody');
        $this->refused(fn () => $this->share(with: ['op_id' => $entry->op_id]), 'twice', '23505');
        foreach ([AgentEntryKind::OPENING, AgentEntryKind::FLOOR, AgentEntryKind::CORRECTION] as $kind) {
            $this->assertSame('-1111.00', $this->makeEntry($this->contract, $kind, '-1111', '2027-01-11', $kind === AgentEntryKind::OPENING ? $this->place : null)->fresh()?->amount);
        }
    }

    public function test_an_entry_is_never_changed_nor_deleted(): void
    {
        $entry = $this->share();
        foreach (['amount' => '2222.00', 'earned_on' => '2027-02-01', 'percent' => '9.99', 'agent_id' => $this->makeAgent()->id, 'facts' => ['kept' => '1'], 'op_id' => 'share:other'] as $column => $value) {
            $this->refused(fn () => $entry->newQuery()->whereKey($entry->id)->toBase()->update([$column => is_array($value) ? json_encode($value) : $value]), $column);
        }
        $this->refused(fn () => $entry->delete(), 'deleted');
        $this->assertSame('1111.00', $entry->fresh()?->amount);
    }

    public function test_an_entry_goes_into_a_waiting_list_and_leaves_only_one_that_was_not_approved(): void
    {
        $entry = $this->share();
        $list = $this->makeList($this->office);
        $payout = $this->makePayout($list, $this->contract, '1111.00', $entry);
        $this->assertSame($payout->id, $entry->fresh()?->payout_id);

        $others = $this->makeContract($this->makeAgent());
        $foreign = $this->makePayout($list, $others);
        $this->refused(fn () => $this->share()->update(['payout_id' => $foreign->id]), "another agent's payout");
        $this->refused(fn () => $entry->update(['payout_id' => $foreign->id]), 'from one payout to another');
        $this->refused(fn () => $this->share(with: ['payout_id' => $payout->id]), 'written into a payout');

        $list->update(['state' => 'rejected', 'decided_by' => $this->second->id, 'decided_at' => now(), 'reject_reason' => 'Sinov']);
        $entry->update(['payout_id' => null]);
        $this->refused(fn () => $entry->update(['payout_id' => $payout->id]), 'into a rejected list');

        $next = $this->makeList($this->office);
        $this->makePayout($next, $this->contract, '1111.00', $entry);
        $next->update(['state' => 'approved', 'decided_by' => $this->second->id, 'decided_at' => now()]);
        $this->refused(fn () => $entry->update(['payout_id' => null]), 'out of an approved list');
        $this->refused(fn () => $this->share()->update(['payout_id' => $next->payouts()->sole()->id]), 'into an approved list');
    }

    public function test_a_list_is_decided_once_by_another_person_and_a_period_has_one(): void
    {
        $list = $this->makeList($this->office);
        $decided = ['decided_by' => $this->second->id, 'decided_at' => now()];
        $this->refused(fn () => $this->makeList($this->second), 'two lists of a period', '23505');
        $this->refused(fn () => $this->makeList($this->office, '2027-02-16', '2027-02-01'), 'ends before it begins');
        $this->refused(fn () => $list->fresh()?->update(['state' => 'approved', 'decided_by' => $this->office->id, 'decided_at' => now()]), 'approved by its maker');
        $this->refused(fn () => $list->fresh()?->update(['state' => 'approved']), 'approved by nobody');
        $this->refused(fn () => $list->fresh()?->update(['state' => 'rejected'] + $decided), 'rejected without a reason');
        $this->refused(fn () => $list->fresh()?->update(['period_to' => '2027-01-31']), 'another period');
        $list->fresh()?->update(['state' => 'rejected', 'reject_reason' => 'Sinov'] + $decided);
        $this->refused(fn () => $list->fresh()?->update(['state' => 'approved', 'reject_reason' => null] + $decided), 'decided twice');
        $this->refused(fn () => $list->fresh()?->delete(), 'deleted');
        // A rejected one is no list of its period any more; its maker may take it back themself
        $again = $this->makeList($this->second);
        $again->update(['state' => 'rejected', 'decided_by' => $this->second->id, 'decided_at' => now(), 'reject_reason' => 'Sinov']);
        $this->assertSame('pending', $this->makeList($this->office)->fresh()?->state->value);
    }

    public function test_a_payout_adds_up_and_is_marked_as_paid_once(): void
    {
        $list = $this->makeList($this->office);
        $sums = ['list_id' => $list->id, 'agent_id' => $this->agent->id, 'contract_id' => $this->contract->id, 'openings' => 1, 'opening_sum' => 3000, 'share_sum' => 2000, 'floor_sum' => 1000, 'correction_sum' => -500,
            'gross' => 5500, 'tax_percent' => '20.00', 'tax' => 1100, 'net' => 4400, 'social_percent' => '30.00', 'social' => 1650];
        $make = fn (array $with) => $list->payouts()->create($with + $sums);
        $this->refused(fn () => $make(['gross' => 5501, 'net' => 4401]), 'gross');
        $this->refused(fn () => $make(['net' => 5500]), 'net');
        $this->refused(fn () => $make(['tax' => 6600, 'net' => -1100]), 'less than nothing to the agent');
        $this->refused(fn () => $make(['share_sum' => -2500, 'gross' => 1000, 'net' => -100]), 'below zero after the tax');
        $this->refused(fn () => $make(['opening_sum' => 0, 'share_sum' => 0, 'floor_sum' => 0, 'correction_sum' => 0, 'gross' => 0, 'tax' => 0, 'net' => 0, 'social' => 0]), 'nothing');
        $this->refused(fn () => $make(['tax_percent' => null]), 'a tax without its percent');
        $this->refused(fn () => $make(['share_sum' => '2000.50', 'gross' => '5500.50', 'net' => '4400.50']), 'tiyin');
        $payout = $make([]);
        $this->refused(fn () => $make([]), 'the same agent and contract twice', '23505');

        $paid = ['paid_at' => now(), 'paid_by' => $this->office->id, 'way' => 'card', 'ref' => 'S-77'];
        $this->refused(fn () => $payout->fresh()?->update($paid), 'paid before the list is approved');
        $list->update(['state' => 'approved', 'decided_by' => $this->second->id, 'decided_at' => now()]);
        $this->refused(fn () => $payout->fresh()?->update(['ref' => null] + $paid), 'paid without the number');
        $this->refused(fn () => DB::table('agent_payouts')->where('id', $payout->id)->update(['way' => 'cash'] + $paid), 'in cash');
        $this->refused(fn () => $payout->fresh()?->update(['social' => 0] + $paid), 'a sum with it');
        $payout->fresh()?->update($paid);
        $this->refused(fn () => $payout->fresh()?->update(['ref' => 'S-78']), 'paid twice');
        $this->refused(fn () => $payout->fresh()?->update(['paid_at' => null, 'paid_by' => null, 'way' => null, 'ref' => null]), 'not paid after all');
        $this->refused(fn () => $payout->fresh()?->delete(), 'deleted');
        $this->refused(fn () => $list->payouts()->create(['agent_id' => $this->makeAgent()->id] + $sums), 'one more in an approved list');
        $this->assertSame('S-77', $payout->fresh()?->ref);
    }

    public function test_an_open_dispute_is_there_once_and_its_answer_is_whole(): void
    {
        $make = fn (array $with = []) => AgentDispute::query()->create($with + ['uuid' => $this->disputeUuid(), 'agent_id' => $this->agent->id, 'place_id' => $this->place->id, 'month' => '2027-01-01', 'kind' => 'orders']);
        $dispute = $make();
        $this->refused(fn () => $make(), 'the same thing twice', '23505');
        $make(['place_id' => null]);
        $this->refused(fn () => $make(['place_id' => null]), 'the same thing of no place twice', '23505');
        $this->refused(fn () => $make(['kind' => 'other']), 'something else, not said what');
        $this->refused(fn () => DB::table('agent_disputes')->where('id', $dispute->id)->update(['kind' => 'nobody']), 'kind');
        $this->refused(fn () => $make(['kind' => 'opening', 'month' => '2027-01-02']), 'the middle of a month');
        $this->refused(fn () => $dispute->update(['answer' => 'Sinov']), 'answered by nobody');
        $dispute->fresh()?->update(['answer' => 'Sinov', 'answered_by' => $this->office->id, 'answered_at' => now()]);
        $this->assertSame('orders', $make()->kind->value, 'again, after the answer');
    }

    public function test_a_store_has_no_right_on_any_of_it(): void
    {
        $this->assertSame([], array_diff(self::TABLES, TenantRls::PLATFORM_ONLY));
        $role = TenantRlsPolicyTest::tenantRole();
        foreach (self::TABLES as $table) {
            $this->assertSame(0, (int) DB::scalar('SELECT count(*) FROM pg_policies WHERE tablename = ?', [$table]), $table);
            foreach ($role !== null ? ['SELECT', 'INSERT', 'UPDATE', 'DELETE'] : [] as $right) {
                $this->assertFalse((bool) DB::scalar('SELECT has_table_privilege(?, ?, ?)', [$role, $table, $right]), "{$table}: {$right}");
            }
        }
        $this->assertSame([null, null], array_values($this->place->fresh()?->only(['pay_counted', 'pay_counted_at']) ?? []));
    }

    /** As they are written at a deploy: once more over what is there, and away again. */
    #[AsSchemaOwner]
    public function test_the_migrations_run_twice_and_back(): void
    {
        $files = glob(database_path('migrations/2027_01_26_1001*.php')) ?: [];
        $this->assertCount(6, $files);
        DB::table('agent_contracts')->delete();
        foreach ($files as $file) {
            (require $file)->up();
        }
        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        $this->assertSame([], array_filter([...self::TABLES], Schema::hasTable(...)));
        $this->assertFalse(Schema::hasColumn('agent_places', 'pay_counted'));
        foreach ($files as $file) {
            (require $file)->up();
        }
        $this->assertSame(self::TABLES, array_values(array_filter(self::TABLES, Schema::hasTable(...))));
    }
}
