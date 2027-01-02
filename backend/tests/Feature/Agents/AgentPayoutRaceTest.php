<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Pay\AgentDisputes;
use App\Domain\Agents\Pay\AgentPayCorrections;
use App\Domain\Agents\Pay\AgentPayouts;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fleet\FleetRaces;
use Tests\TestCase;

/** Two people of the office at the same moment, each on a connection of their own: one list, one decision, one payment. */
class AgentPayoutRaceTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOffice;
    use FleetRaces;

    private const TABLES = ['agent_entries', 'agent_payouts', 'agent_payout_lists', 'agent_disputes', 'agent_contracts'];

    private User $boss;

    private Agent $ali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces(function () {
            $this->setUpPayOffice();
            $this->boss = User::factory()->create(['name' => 'Rahbar', 'role' => UserRole::CUSTOMER, 'platform_role' => 'superadmin']);
            $this->ali = $this->makeAgent();
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->office)) {
            foreach (self::TABLES as $table) {
                $this->asSchemaOwner("ALTER TABLE {$table} DISABLE TRIGGER USER");
                DB::table($table)->delete();
                $this->asSchemaOwner("ALTER TABLE {$table} ENABLE TRIGGER USER");
            }
            DB::table('settings')->where('key', 'like', 'agents\_%')->delete();
            Agent::query()->delete();
            User::query()->whereKey(User::query()->where('role', 'agent')->pluck('id')->push($this->office->id)->push($this->boss->id ?? 0))->forceDelete();
            $this->district->delete();
            $this->region->delete();
        }
        $this->tearDownRaces();
        parent::tearDown();
    }

    /** @return list<string> sorted: `ok`, or the reason of the refusal */
    private function both(\Closure $one, \Closure $two, \Closure $hold): array
    {
        $said = $this->race(2, function (int $i) use ($one, $two) {
            try {
                [$one, $two][$i]();

                return 'ok';
            } catch (AgentRefusal $refusal) {
                return $refusal->reason->value;
            }
        }, $hold);
        sort($said);

        return $said;
    }

    public function test_two_at_once(): void
    {
        $contract = $this->makeContract($this->ali, ['starts_on' => '2026-01-01']);
        $day = now('Asia/Tashkent')->subMonths(2)->toDateString();
        foreach (range(1, 7) as $i) {
            $this->makeEntry($contract, AgentEntryKind::FLOOR, '101', $day);
        }
        $payouts = app(AgentPayouts::class);
        $gate = fn () => AgentPayRun::lock();

        $this->assertSame(['list_exists', 'ok'], $this->both(fn () => $payouts->make($this->office), fn () => $payouts->make($this->boss), $gate));
        $list = AgentPayoutList::query()->sole();
        $this->assertSame([7, '707.00'], [AgentEntry::query()->where('payout_id', AgentPayout::query()->sole()->id)->count(), AgentPayout::query()->sole()->gross]);
        if ($list->created_by === $this->boss->id) {
            $payouts->reject($list->id, $this->boss, 'Xato');
            $list = $payouts->make($this->office);
        }

        // One approves while the other takes it back: one of the two, whole
        $row = fn () => AgentPayoutList::query()->whereKey($list->id)->lockForUpdate()->first();
        $this->assertSame(['list_decided', 'ok'], $this->both(fn () => $payouts->approve($list->id, $this->boss), fn () => $payouts->reject($list->id, $this->office, 'Xato'), $row));
        $rejected = $list->refresh()->state->value === 'rejected';
        $this->assertSame($rejected ? 0 : 7, AgentEntry::query()->whereNotNull('payout_id')->count());
        if ($rejected) {
            $list = $payouts->make($this->office);
        }
        // The same person twice is one decision
        $this->assertSame(['ok', 'ok'], $this->both(fn () => $payouts->approve($list->id, $this->boss), fn () => $payouts->approve($list->id, $this->boss), $row));
        $this->assertSame([$this->boss->id, 7], [$list->refresh()->decided_by, AgentEntry::query()->whereNotNull('payout_id')->count()]);

        // Paid twice, by two people with two transfers
        $id = AgentPayout::query()->where('list_id', $list->id)->sole()->id;
        $pay = fn (User $by, string $ref) => fn () => $payouts->pay($list->id, $id, $by, \App\Domain\Agents\Enums\AgentPayWay::CARD, $ref);
        $this->assertSame(['already_paid', 'ok'], $this->both($pay($this->office, 'N-1'), $pay($this->boss, 'N-2'), $row));
        $payout = AgentPayout::query()->whereKey($id)->sole();
        $this->assertContains([$payout->paid_by, $payout->ref], [[$this->office->id, 'N-1'], [$this->boss->id, 'N-2']]);
    }

    /** A correction written while a list is being made is in it whole, or waits for the next; and one key writes one. */
    public function test_a_correction_meanwhile(): void
    {
        $contract = $this->makeContract($this->ali, ['starts_on' => '2026-01-01']);
        $this->makeEntry($contract, AgentEntryKind::FLOOR, '1000', now('Asia/Tashkent')->subMonths(2)->toDateString());
        $corrections = app(AgentPayCorrections::class);
        $correct = fn () => $corrections->write($this->ali->id, ['amount' => '50', 'reason' => 'Sinov'], $this->office, 'bir');
        $this->assertSame(['ok', 'ok'], $this->both(fn () => app(AgentPayouts::class)->make($this->boss), $correct, fn () => AgentPayRun::lock()));
        $payout = AgentPayout::query()->sole();
        $this->assertSame($payout->gross, Money::sum(...AgentEntry::query()->where('payout_id', $payout->id)->pluck('amount'))->toString());
        $this->assertSame(['ok', 'ok'], $this->both($correct, $correct, fn () => AgentPayRun::lock()));
        $this->assertSame(1, AgentEntry::query()->where('kind', 'correction')->count());
    }

    public function test_one_dispute_and_one_answer(): void
    {
        $disputes = app(AgentDisputes::class);
        $uuid = $this->disputeUuid();
        $write = fn (string $uuid) => fn () => $disputes->write($this->ali, ['uuid' => $uuid, 'month' => now()->subMonth()->format('Y-m'), 'kind' => 'orders']);
        $agent = fn () => Agent::query()->whereKey($this->ali->id)->lockForUpdate()->first();
        $this->assertSame(['ok', 'ok'], $this->both($write($uuid), $write($uuid), $agent));
        $this->assertSame(1, AgentDispute::query()->count());
        $answer = fn (string $said) => fn () => $disputes->answer($uuid, $said, $this->office);
        $this->assertSame(['dispute_answered', 'ok'], $this->both($answer('Birinchi'), $answer('Ikkinchi'), fn () => AgentDispute::query()->lockForUpdate()->first()));
        $this->assertSame(['dispute_open', 'ok'], $this->both($write($this->disputeUuid()), $write($this->disputeUuid()), $agent));
    }
}
