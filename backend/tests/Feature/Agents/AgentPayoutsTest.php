<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentContracts;
use App\Domain\Agents\Pay\Models\AgentContract as Contract;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Domain\Agents\People\AgentOffice;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** Paying RIZQIM's field agents: a list a period, two people, each line in one payout (docs/AGENTS.md). */
class AgentPayoutsTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOffice;
    use RefreshDatabase;

    private Agent $ali;

    private Agent $vali;

    private AgentPlace $place;

    /** Under a civil-law contract */
    private Contract $gpx;

    private Contract $yatt;

    private User $maker;

    private User $boss;

    private string $makerToken;

    private string $bossToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayOffice();
        config(['services.agent_telegram.bot_token' => 'agentlar-boti', 'services.telegram.webapp_url' => 'https://app.example.uz/']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
        $this->on('2027-02-17 10:00');
        $this->ali = $this->makeAgent(name: 'Ali Agent');
        $this->vali = $this->makeAgent(name: 'Vali Agent');
        $this->place = $this->makePlace($this->ali, ['name' => 'Namuna oshxonasi']);
        $this->gpx = $this->makeContract($this->ali, ['kind' => 'gpx', 'number' => 'G-1']);
        $this->yatt = $this->makeContract($this->vali, ['number' => 'Y-1']);
        $this->maker = $this->makeMember(PlatformRole::FINANCE);
        $this->boss = $this->makeMember();
        $this->signInBoth();
    }

    private function on(string $tashkent): void
    {
        $this->travelTo(Carbon::parse($tashkent, 'Asia/Tashkent'));
    }

    private function signInBoth(): void
    {
        $this->makerToken = $this->confirmedSession($this->maker);
        $this->bossToken = $this->confirmedSession($this->boss);
    }

    private function earned(Contract $contract, string $amount, string $on = '2027-02-10', AgentEntryKind $kind = AgentEntryKind::SHARE, array $with = []): AgentEntry
    {
        $place = $contract->agent_id === $this->ali->id ? $this->place : null;

        return $this->makeEntry($contract, $kind, $amount, $on, $place ?? AgentPlace::query()->firstWhere('agent_id', $contract->agent_id) ?? $this->makePlace($contract->agent, ['name' => 'Namuna choyxonasi']), $with);
    }

    private function approved(): int
    {
        $list = $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated()->json('data.id');
        $this->payJson("/agent-pay/lists/{$list}/approve", $this->bossToken)->assertOk();

        return $list;
    }

    private function messages(): array
    {
        return Http::recorded()->map(fn (array $pair) => [(int) $pair[0]['chat_id'], (string) $pair[0]['text']])->values()->all();
    }

    public function test_a_period_is_listed_approved_by_the_superadmin_and_paid(): void
    {
        $this->earned($this->gpx, '7777', kind: AgentEntryKind::OPENING, with: ['facts' => ['orders' => [5], 'customers' => [6], 'marks' => [
            'counted' => 44, 'joined' => 2, 'left_out' => 1, 'near' => 2, 'elsewhere' => 0, 'new_accounts' => 3, 'cash_pickup' => 1, 'first_at' => '2027-02-01T07:40:00+00:00', 'last_at' => null, 'debt_over_limit' => false]]]);
        $this->earned($this->gpx, '1234');
        $this->earned($this->gpx, '1000', '2027-02-15');
        $this->earned($this->gpx, '-34', '2027-02-15', AgentEntryKind::CORRECTION);
        // Of an earlier period, written after its list
        $this->earned($this->yatt, '4321', '2027-01-20');
        $this->earned($this->yatt, '555', '2027-01-31', AgentEntryKind::FLOOR, ['facts' => ['opened' => 8, 'without_orders' => 7]]);
        // Of the period that runs: not yet
        $later = $this->earned($this->yatt, '9999', '2027-02-16');

        $tab = $this->adminJson('GET', '/agent-pay', $this->makerToken);
        AgentContract::assertAnswers('admin.agent_pay', $tab);
        $this->assertSame([], $this->runs, 'reading works nothing out');
        $this->assertSame(['2027-02-01', '2027-02-15', '2027-02-27', null], [$tab->json('data.next.period_from'), $tab->json('data.next.period_to'), $tab->json('data.next.pays_on'), $tab->json('data.why_not')]);

        $made = $this->payJson('/agent-pay/lists', $this->makerToken);
        AgentContract::assertAnswers('admin.agent_pay_list_created', $made);
        $this->assertCount(1, $this->runs, 'once, before the list');
        // 9977 × 7.77 % = 775.2129, × 8.88 % = 885.9576
        $this->assertSame(['agents' => 2, 'openings' => 1, 'opening_sum' => '7777.00', 'share_sum' => '6555.00', 'floor_sum' => '555.00', 'correction_sum' => '-34.00',
            'gross' => '14853.00', 'tax' => '775.00', 'net' => '14078.00', 'social' => '886.00', 'cost' => '15739.00'], $made->json('data.totals'));
        $this->assertSame($made->json('data.totals'), $tab->json('data.next.totals'), 'what was shown is what was made');
        $this->assertSame(['four_eyes', ['payouts' => 0, 'of' => 2, 'net' => '0.00'], 'pending'], [$made->json('data.approve_why_not.reason'), $made->json('data.paid'), $made->json('data.state')]);
        [$ali, $vali] = $made->json('data.payouts');
        $this->assertSame(['Ali Agent', 'gpx', 'G-1', 1, '9977.00', '7.77', '775.00', '9202.00', '8.88', '886.00'],
            [$ali['agent']['name'], $ali['contract']['kind'], $ali['contract']['number'], $ali['openings'], $ali['gross'], $ali['tax_percent'], $ali['tax'], $ali['net'], $ali['social_percent'], $ali['social']]);
        $this->assertSame(['Vali Agent', '4876.00', null, '0.00', '4876.00', null, '0.00'], [$vali['agent']['name'], $vali['gross'], $vali['tax_percent'], $vali['tax'], $vali['net'], $vali['social_percent'], $vali['social']]);
        $this->assertSame([['opening', '7777.00', 44], ['correction', '-34.00', null]], array_map(fn (array $entry) => [$entry['kind'], $entry['amount'], $entry['marks']['counted'] ?? null], $ali['entries']));
        $this->assertSame([['place' => ['uuid' => $this->place->uuid, 'name' => 'Namuna oshxonasi'], 'orders' => 2, 'customers' => 0, 'amount' => '2234.00', 'debt' => '0.00', 'debt_over_limit' => false]], $ali['shares']);
        $this->assertSame([['floor', ['opened' => 8, 'without_orders' => 7]]], array_map(fn (array $entry) => [$entry['kind'], $entry['floor']], $vali['entries']));
        $this->assertNull($later->refresh()->payout_id);
        $list = $made->json('data.id');

        // Nobody is paid before the approval
        $pay = ['payout_id' => $ali['id'], 'way' => 'card', 'ref' => 'N-700'];
        AgentContract::assertAnswers('admin.agent_pay_list_paid.409.list_not_approved', $this->payJson("/agent-pay/lists/{$list}/paid", $this->makerToken, $pay));
        $approved = $this->payJson("/agent-pay/lists/{$list}/approve", $this->bossToken);
        AgentContract::assertAnswers('admin.agent_pay_list_approved', $approved);
        $this->assertSame(['approved', $this->boss->id, 'list_decided'], [$approved->json('data.state'), $approved->json('data.decided_by.id'), $approved->json('data.approve_why_not.reason')]);
        $this->assertSame([], $this->messages());

        $paid = $this->payJson("/agent-pay/lists/{$list}/paid", $this->makerToken, $pay);
        AgentContract::assertAnswers('admin.agent_pay_list_paid', $paid);
        $this->assertSame(['payouts' => 1, 'of' => 2, 'net' => '9202.00'], $paid->json('data.paid'));
        $this->assertSame(['card', 'Kartaga', 'N-700', $this->maker->id], [$paid->json('data.payouts.0.paid.way'), $paid->json('data.payouts.0.paid.way_label'), $paid->json('data.payouts.0.paid.ref'), $paid->json('data.payouts.0.paid.by.id')]);
        $this->assertNull($paid->json('data.payouts.1.paid'));

        $log = AuditLog::query()->where('action', 'like', 'admin.agents.%')->orderBy('id')->get();
        $this->assertSame(['admin.agents.payouts.created', 'admin.agents.payouts.approved', 'admin.agents.payouts.paid'], $log->pluck('action')->all());
        $this->assertSame([[null, ['state' => 'pending']], [['state' => 'pending'], ['state' => 'approved']], [['paid' => false], ['paid' => true]]], $log->map(fn (AuditLog $line) => [$line->before, $line->after])->all());
        $this->assertSame(['9202.00', 'N-700'], [$log[2]->payload_json['net'], $log[2]->payload_json['ref']]);

        // One message to who was paid, without the sum
        $this->assertCount(1, $this->messages());
        $this->assertSame($this->ali->telegram_id, $this->messages()[0][0]);
        $this->assertStringContainsString("Haqingiz to'landi", $this->messages()[0][1]);
        $this->assertDoesNotMatchRegularExpression('/\d/', $this->messages()[0][1]);

        // The next period takes what is left
        $this->on('2027-03-01 00:00');
        $this->signInBoth();
        $next = $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated();
        $this->assertSame(['2027-02-16', '2027-02-28', '9999.00'], [$next->json('data.period_from'), $next->json('data.period_to'), $next->json('data.totals.gross')]);
        $this->assertSame([$next->json('data.id'), $list], array_column($this->adminJson('GET', '/agent-pay', $this->makerToken)->json('data.lists'), 'id'));
    }

    public function test_a_second_list_of_a_period_is_refused_and_names_the_first(): void
    {
        $this->earned($this->yatt, '1000');
        $key = 'bir-marta-1';
        $list = $this->payJson('/agent-pay/lists', $this->makerToken, key: $key)->assertCreated()->json('data.id');
        $this->payJson('/agent-pay/lists', $this->makerToken, key: $key)->assertCreated()->assertJsonPath('data.id', $list);
        $this->earned($this->yatt, '500');
        foreach ([$this->makerToken, $this->bossToken] as $token) {
            $again = $this->payJson('/agent-pay/lists', $token);
            AgentContract::assertAnswers('admin.agent_pay_list_created.409.list_exists', $again);
            $this->assertSame([$list, "1–15-fevral uchun ro'yxat tuzilgan."], [$again->json('data.list_id'), $again->json('message')], 'the screen may stand on the next period already');
        }
        $this->assertSame([1, 1, 1], [AgentPayoutList::query()->count(), AgentPayout::query()->count(), count($this->runs)]);
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.agents.payouts.created')->count());

        // What came late is shown with the period that runs, which cannot be listed yet
        $tab = $this->adminJson('GET', '/agent-pay', $this->makerToken);
        AgentContract::assertAnswers('admin.agent_pay.period_open', $tab);
        $this->assertSame(['2027-02-16', '2027-02-28', '500.00', 'period_open'], [$tab->json('data.next.period_from'), $tab->json('data.next.period_to'), $tab->json('data.next.totals.gross'), $tab->json('data.why_not.reason')]);
    }

    public function test_the_list_holds_what_the_last_run_has_brought(): void
    {
        $this->setUpPayOffice(fn () => $this->earned($this->yatt, '321'));
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated()->assertJsonPath('data.totals.gross', '321.00');
    }

    /** The run may take minutes: whoever presses meanwhile is told at once, and starts nothing. */
    public function test_a_list_is_made_by_one_at_a_time(): void
    {
        $meanwhile = null;
        $this->setUpPayOffice(function () use (&$meanwhile) {
            $meanwhile ??= $this->payJson('/agent-pay/lists', $this->bossToken);
        });
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertStatus(422)->assertJsonPath('data.reason', 'nothing_to_pay');
        AgentContract::assertAnswers('admin.agent_pay_list_created.409.list_being_made', $meanwhile);
        $this->earned($this->yatt, '321');
        $this->payJson('/agent-pay/lists', $this->bossToken)->assertCreated();
    }

    public function test_why_no_list_can_be_made(): void
    {
        $refused = function (string $reason) {
            AgentContract::assertAnswers("admin.agent_pay_list_created.422.{$reason}", $this->payJson('/agent-pay/lists', $this->makerToken));
            $tab = $this->adminJson('GET', '/agent-pay', $this->makerToken);
            AgentContract::assertAnswers('admin.agent_pay', $tab);
            $this->assertSame($reason, $tab->json('data.why_not.reason'));

            return $tab->json('data');
        };
        $this->assertSame('0.00', $refused('nothing_to_pay')['next']['totals']['cost']);
        // Owed nothing, or less: no payout, and the lines wait
        $this->earned($this->gpx, '300');
        $this->earned($this->gpx, '-300');
        $this->earned($this->yatt, '-1');
        $refused('nothing_to_pay');

        $this->earned($this->gpx, '1000');
        foreach (['agents_tax_percent' => '7.77', 'agents_social_percent' => '8.88'] as $key => $value) {
            $this->typed([$key => '']);
            $data = $refused('tax_unset');
            $this->assertSame([null, null, null, null, '1000.00'], [$data['next']['totals']['tax'], $data['next']['totals']['net'], $data['next']['totals']['social'], $data['next']['totals']['cost'], $data['next']['totals']['gross']]);
            $this->assertSame(['payday' => false, 'tax' => true], $data['unset']);
            $this->typed([$key => $value]);
        }
        $this->typed(['agents_payday_end' => '']);
        $this->assertSame([null, true], [($data = $refused('payday_unset'))['next'], $data['unset']['payday']]);
        $this->assertSame(0, AgentPayoutList::query()->count() + AgentPayout::query()->count() + AgentEntry::query()->whereNotNull('payout_id')->count());

        // Zero is a tax; a sole trader needs none typed
        $this->typed(['agents_payday_end' => '26', 'agents_tax_percent' => '0', 'agents_social_percent' => '0']);
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated()->assertJsonPath('data.totals.net', '1000.00')->assertJsonPath('data.payouts.0.tax_percent', '0.00')->assertJsonCount(1, 'data.payouts');
    }

    public function test_a_list_of_sole_traders_needs_no_taxes(): void
    {
        $this->typed(['agents_tax_percent' => '', 'agents_social_percent' => '']);
        $this->earned($this->yatt, '1000');
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated()->assertJsonPath('data.totals.cost', '1000.00');
    }

    /** An agent left out of the list because they owe is named, and so is the contract; that of one that is over nobody takes by itself. */
    public function test_debts_and_a_contract_to_come_are_said(): void
    {
        $this->gpx->update(['ends_on' => '2027-02-05']);
        $this->earned($this->gpx, '-700', '2027-02-04');
        $this->earned($this->gpx, '100', '2027-02-05');
        $this->earned($this->yatt, '-50', '2027-02-04');
        $tab = function (): array {
            AgentContract::assertAnswers('admin.agent_pay', $tab = $this->adminJson('GET', '/agent-pay', $this->makerToken));

            return $tab->json('data');
        };
        $debt = fn (\App\Domain\Agents\Pay\Models\AgentContract $contract, string $sum, bool $old) => ['agent' => ['id' => $contract->agent_id, 'name' => $contract->agent->user->name], 'contract' => ['id' => $contract->id, 'number' => $contract->number], 'sum' => $sum, 'old' => $old];
        $this->assertEquals([$debt($this->gpx, '600.00', true), $debt($this->yatt, '50.00', false)], $tab()['debts']);
        $this->assertNull($tab()['no_contract'][0]['starts_on']);
        $second = $this->makeContract($this->ali, ['number' => 'Y-2', 'starts_on' => '2027-02-25']);
        $this->assertSame(['2027-02-05', '2027-02-25'], [($none = $tab()['no_contract'][0])['ended_on'], $none['starts_on']]);

        // The office takes it from the new one, in two parts
        $second->update(['starts_on' => '2027-02-06']);
        $this->makeEntry($second, AgentEntryKind::CORRECTION, '-400', '2027-02-10');
        $this->makeEntry($second, AgentEntryKind::CORRECTION, '900', '2027-02-10');
        $this->assertSame(['200.00', '50.00'], array_column($tab()['debts'], 'sum'));
        $this->makeEntry($second, AgentEntryKind::CORRECTION, '-200', '2027-02-10');
        $this->assertSame(['50.00'], array_column($tab()['debts'], 'sum'));
    }

    /** Half up, of the payout's gross and not of its lines; frozen with it. */
    public function test_taxes_are_rounded_once_and_kept(): void
    {
        $this->typed(['agents_tax_percent' => '12.50', 'agents_social_percent' => '0.05']);
        foreach (['1', '1', '2'] as $amount) {
            $this->earned($this->gpx, $amount);
        }
        // 4 × 12.5 % = 0.50 → 1, while 1, 1 and 2 by themselves are nothing; 4 × 0.05 % = 0
        $list = $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated()->assertJsonPath('data.payouts.0.tax', '1.00')->assertJsonPath('data.payouts.0.net', '3.00')->assertJsonPath('data.payouts.0.social', '0.00')->json('data.id');
        $this->typed(['agents_tax_percent' => '33', 'agents_social_percent' => '44']);
        $this->adminJson('GET', "/agent-pay/lists/{$list}", $this->makerToken)->assertJsonPath('data.payouts.0.tax_percent', '12.50')->assertJsonPath('data.totals.tax', '1.00');
    }

    public function test_an_agent_with_two_contracts_has_two_payouts(): void
    {
        $this->gpx->update(['ends_on' => '2027-02-05']);
        $second = $this->makeContract($this->ali, ['number' => 'Y-2', 'starts_on' => '2027-02-06']);
        $this->earned($this->gpx, '1000', '2027-02-03');
        $this->earned($second, '2000', '2027-02-08');
        $made = $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated();
        $this->assertSame([1, 2, [['Y-2', '0.00'], ['G-1', '78.00']]], [$made->json('data.totals.agents'), $made->json('data.paid.of'), array_map(fn (array $payout) => [$payout['contract']['number'], $payout['tax']], $made->json('data.payouts'))]);
    }

    public function test_a_rejected_list_frees_its_lines_and_keeps_its_sums(): void
    {
        $entry = $this->earned($this->yatt, '5000');
        $first = $this->payJson('/agent-pay/lists', $this->makerToken)->json('data.id');
        $this->payJson("/agent-pay/lists/{$first}/reject", $this->bossToken)->assertStatus(422);
        // Whoever made it may take it back as well
        $rejected = $this->payJson("/agent-pay/lists/{$first}/reject", $this->makerToken, ['reason' => 'Xato bor']);
        AgentContract::assertAnswers('admin.agent_pay_list_rejected', $rejected);
        $this->assertSame(['rejected', 'Xato bor', $this->maker->id, '5000.00', [], []], [$rejected->json('data.state'), $rejected->json('data.reject_reason'), $rejected->json('data.decided_by.id'),
            $rejected->json('data.totals.gross'), $rejected->json('data.payouts.0.entries'), $rejected->json('data.payouts.0.shares')]);
        $this->assertNull($entry->refresh()->payout_id);
        $this->payJson("/agent-pay/lists/{$first}/reject", $this->makerToken, ['reason' => 'Xato bor'])->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.agents.payouts.rejected')->count());
        AgentContract::assertAnswers('admin.agent_pay_list_rejected.409.list_decided', $this->payJson("/agent-pay/lists/{$first}/reject", $this->bossToken, ['reason' => 'Xato bor']));
        AgentContract::assertAnswers('admin.agent_pay_list_approved.409.list_decided', $this->payJson("/agent-pay/lists/{$first}/approve", $this->bossToken));

        $this->earned($this->yatt, '1000');
        $second = $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated()->assertJsonPath('data.totals.gross', '6000.00')->json('data.id');
        $this->payJson("/agent-pay/lists/{$second}/approve", $this->bossToken)->assertOk();
        $this->payJson("/agent-pay/lists/{$second}/reject", $this->bossToken, ['reason' => 'Kech qoldi'])->assertStatus(409);
        $this->assertSame(AgentPayout::query()->where('list_id', $second)->sole()->id, $entry->refresh()->payout_id);
    }

    public function test_a_mark_of_payment_is_made_once(): void
    {
        $this->earned($this->yatt, '1000');
        $list = $this->approved();
        $id = AgentPayout::query()->sole()->id;
        $pay = fn (string $token, array $with = [], ?string $key = null) => $this->payJson("/agent-pay/lists/{$list}/paid", $token, $with + ['payout_id' => $id, 'way' => 'bank', 'ref' => 'N-1'], $key);
        $pay($this->makerToken, key: 'tolov-1')->assertOk();
        $this->travel(1)->hours();
        $this->signInBoth();
        $at = AgentPayout::query()->sole()->paid_at;
        $pay($this->makerToken, key: 'tolov-1')->assertOk();
        // And when the answer of the first is kept no more
        $pay($this->makerToken)->assertOk()->assertJsonPath('data.paid.payouts', 1);
        $this->assertEquals($at, AgentPayout::query()->sole()->paid_at);
        foreach ([$pay($this->makerToken, ['ref' => 'N-2']), $pay($this->makerToken, ['way' => 'card']), $pay($this->bossToken)] as $other) {
            AgentContract::assertAnswers('admin.agent_pay_list_paid.409.already_paid', $other);
        }
        $this->assertSame([1, 1], [count($this->messages()), AuditLog::query()->where('action', 'admin.agents.payouts.paid')->count()]);
        // Of another list, or of none
        $pay($this->makerToken, ['payout_id' => 999_999])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->payJson('/agent-pay/lists/999999/paid', $this->makerToken, ['payout_id' => $id, 'way' => 'bank', 'ref' => 'N-1'])->assertNotFound();
        $this->adminJson('GET', '/agent-pay/lists/999999', $this->bossToken)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->payJson('/agent-pay/lists/999999/approve', $this->bossToken)->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    /** The office can turn pay to somebody by a contract of days gone by or by another's places: whoever approves sees both, and by whom. */
    public function test_the_list_says_who_typed_the_contract_and_who_moved_places_to_them(): void
    {
        $sales = $this->makeMember(PlatformRole::SALES, attributes: ['name' => 'Savdo Namunayev']);
        $move = function (string $on, AgentPlace $place, Agent $to) use ($sales): void {
            $this->on($on);
            Agents::rows(fn () => app(AgentOffice::class)->movePlaces($place->refresh()->agent_id, $to->id, [$place->uuid], $sales));
        };
        $other = $this->makePlace($this->ali, ['name' => 'Namuna somsaxonasi']);
        $move('2027-01-31 23:59', $other, $this->vali);
        $this->on('2027-02-10 09:00');
        $late = AgentContracts::add($this->makeAgent(name: 'Salim Agent')->id, ['kind' => 'yatt', 'number' => 'N-1', 'starts_on' => '2027-02-10'], $sales)[0];
        $move('2027-02-01 00:00', $this->place, $this->vali);
        $move('2027-02-15 23:59', $this->place, $this->ali);
        $move('2027-02-16 00:00', $this->place, $this->vali);
        $this->on('2027-02-17 12:00');
        $this->signInBoth();
        $this->earned($this->gpx, '1000');
        $this->earned($this->yatt, '1001');
        $this->makeEntry(Contract::query()->findOrFail($late['id']), AgentEntryKind::FLOOR, '1002', '2027-02-11');
        $by = ['id' => $sales->id, 'name' => 'Savdo Namunayev'];
        $office = ['id' => $this->office->id, 'name' => $this->office->name];
        $contract = fn (array $payout) => array_diff_key($payout['contract'], ['id' => 0, 'kind' => 0]);
        $list = $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated();
        [$salim, $vali, $ali] = $list->json('data.payouts');
        $this->assertSame(['number' => 'N-1', 'starts_on' => '2027-02-10', 'typed_at' => '2027-02-10T04:00:00+00:00', 'typed_by' => $by, 'typed_late' => false], $contract($salim));
        $this->assertSame(['number' => 'G-1', 'starts_on' => '2027-01-01', 'typed_at' => '2027-02-17T05:00:00+00:00', 'typed_by' => $office, 'typed_late' => true], $contract($ali));
        $place = ['uuid' => $this->place->uuid, 'name' => 'Namuna oshxonasi'];
        $this->assertSame([['place' => $place, 'from' => ['id' => $this->ali->id, 'name' => 'Ali Agent'], 'at' => '2027-01-31T19:00:00+00:00', 'by' => $by]], $vali['moved_in']);
        $this->assertSame([['place' => $place, 'from' => ['id' => $this->vali->id, 'name' => 'Vali Agent'], 'at' => '2027-02-15T18:59:00+00:00', 'by' => $by]], $ali['moved_in']);
        $this->assertSame([], $salim['moved_in']);

        // The first day is moved back afterwards: that is what was typed last, and by whom. Anything else of it changes nothing here
        $this->on('2027-02-17 13:00');
        AgentContracts::change($salim['agent']['id'], $late['id'], ['kind' => 'yatt', 'number' => 'N-1', 'starts_on' => '2027-02-09', 'ends_on' => null], $this->boss);
        $this->on('2027-02-18 10:00');
        AgentContracts::change($salim['agent']['id'], $late['id'], ['kind' => 'yatt', 'number' => 'N-1', 'starts_on' => '2027-02-09', 'ends_on' => '2027-12-31'], $sales);
        $this->signInBoth();
        $salim = $this->adminJson('GET', "/agent-pay/lists/{$list->json('data.id')}", $this->bossToken)->json('data.payouts.0');
        $this->assertSame(['number' => 'N-1', 'starts_on' => '2027-02-09', 'typed_at' => '2027-02-17T08:00:00+00:00', 'typed_by' => ['id' => $this->boss->id, 'name' => $this->boss->name], 'typed_late' => true], $contract($salim));
    }

    /** The pay-days may change at any time: no day is in two lists, and none is left out of both. */
    public function test_the_days_a_list_covered_are_not_listed_again_when_the_pay_days_change(): void
    {
        $this->earned($this->yatt, '1000', '2027-02-10');
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated();
        $this->typed(['agents_payday_mid' => '']);
        $this->earned($this->yatt, '2000', '2027-02-20');
        $this->on('2027-03-02 10:00');
        $this->signInBoth();
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertCreated()->assertJsonPath('data.period_from', '2027-02-16')->assertJsonPath('data.period_to', '2027-02-28')
            ->assertJsonPath('data.pays_on', '2027-03-26')->assertJsonPath('data.totals.gross', '2000.00');
        $this->typed(['agents_payday_mid' => '27']);
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertStatus(409)->assertJsonPath('code', 'list_exists');
    }

    public function test_what_the_office_has_still_to_do(): void
    {
        $named = fn (string $name, array $contracts = [], array $with = []) => tap($this->makeAgent($with, $name), fn (Agent $agent) => array_map(fn (array $one) => $this->makeContract($agent, $one), $contracts));
        $named('Hech qachon');
        $named('Tugagan', [['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30'], ['starts_on' => '2027-01-01', 'ends_on' => '2027-02-16'], ['starts_on' => '2027-02-17', 'ends_on' => '2027-02-16']]);
        $named('Boshlanmagan', [['starts_on' => '2027-02-18']]);
        $named('Taklifda', with: ['joined_at' => null, 'consent_at' => null, 'consent_version' => null]);
        $named('Bloklangan', with: ['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);
        $named('Bugun tugaydi', [['ends_on' => '2027-02-17']]);
        $named("O'n to'rt kun", [['ends_on' => '2027-03-03']]);
        $named("O'n besh kun", [['ends_on' => '2027-03-04']]);
        $named('Davomi bor', [['ends_on' => '2027-02-20'], ['starts_on' => '2027-02-21']]);
        AgentDispute::query()->create(['uuid' => $this->disputeUuid(), 'agent_id' => $this->ali->id, 'month' => '2027-02-01', 'kind' => 'orders']);
        AgentDispute::query()->create(['uuid' => $this->disputeUuid(), 'agent_id' => $this->ali->id, 'month' => '2027-02-01', 'kind' => 'opening', 'answer' => 'Javob', 'answered_by' => $this->office->id, 'answered_at' => now()]);

        $tab = $this->adminJson('GET', '/agent-pay', $this->makerToken)->json('data');
        $this->assertSame([['Hech qachon', null], ['Tugagan', '2027-02-16'], ['Boshlanmagan', null]], array_map(fn (array $one) => [$one['name'], $one['ended_on']], $tab['no_contract']));
        $this->assertSame([['Bugun tugaydi', '2027-02-17'], ["O'n to'rt kun", '2027-03-03']], array_map(fn (array $one) => [$one['name'], $one['ends_on']], $tab['ending_soon']));
        $this->assertSame(1, $tab['open_disputes']);
    }

    /** An order whose share was all taken back is none; one taken back after its list still lowers the place's sum. */
    public function test_shares_are_counted_by_place(): void
    {
        $this->earned($this->yatt, '900', with: ['order_id' => 11]);
        $this->earned($this->yatt, '700', with: ['order_id' => 12]);
        $this->earned($this->yatt, '-700', with: ['order_id' => 12]);
        $this->earned($this->yatt, '-50', with: ['order_id' => 13]);
        $this->payJson('/agent-pay/lists', $this->makerToken)->assertJsonPath('data.payouts.0.shares.0.orders', 1)->assertJsonPath('data.payouts.0.shares.0.amount', '850.00');
    }

    public function test_the_lists_are_read_by_pages(): void
    {
        foreach (range(1, 23) as $i) {
            $list = $this->makeList($this->maker, $day = Carbon::parse('2026-01-01')->addDays($i)->toDateString(), $day);
            $this->makePayout($list, $this->yatt);
        }
        $first = $this->adminJson('GET', '/agent-pay', $this->makerToken)->assertJsonCount(20, 'data.lists')->json('data');
        $second = $this->adminJson('GET', '/agent-pay?cursor=' . $first['next_cursor'], $this->makerToken)->assertJsonCount(3, 'data.lists')->assertJsonPath('data.next_cursor', null)->json('data');
        $ids = array_column([...$first['lists'], ...$second['lists']], 'id');
        $this->assertSame([23, $ids[0] - 22], [count(array_unique($ids)), $ids[22]]);
    }

    public function test_a_blocked_agent_is_paid_and_not_written_to(): void
    {
        $this->earned($this->yatt, '1000');
        $this->vali->update(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);
        $list = $this->approved();
        $this->payJson("/agent-pay/lists/{$list}/paid", $this->makerToken, ['payout_id' => AgentPayout::query()->sole()->id, 'way' => 'bank', 'ref' => 'N-1'])->assertOk();
        $this->assertSame([], $this->messages());
    }

    /** @return list<list<mixed>> the rows of the sheet, the headers first */
    private function sheet(string $query): array
    {
        /** @var \Symfony\Component\HttpFoundation\BinaryFileResponse $file */
        $file = $this->adminJson('GET', "/exports/agent-pay?{$query}", $this->makerToken)->assertOk()->baseResponse;
        $reader = new Reader();
        $reader->open($file->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $rows["To'lovlar"];
    }

    public function test_the_list_and_the_month_as_a_spreadsheet(): void
    {
        $this->earned($this->gpx, '2000');
        $this->earned($this->yatt, '500');
        $rejected = $this->payJson('/agent-pay/lists', $this->makerToken)->json('data.id');
        $this->payJson("/agent-pay/lists/{$rejected}/reject", $this->makerToken, ['reason' => 'Xato bor'])->assertOk();
        $list = $this->approved();
        $payout = AgentPayout::query()->where('list_id', $list)->where('agent_id', $this->ali->id)->sole();
        $this->payJson("/agent-pay/lists/{$list}/paid", $this->makerToken, ['payout_id' => $payout->id, 'way' => 'card', 'ref' => 'N-700'])->assertOk();

        $rows = $this->sheet("list_id={$list}");
        $ali = collect(array_slice($rows, 1))->map(fn (array $row) => array_combine($rows[0], $row))->firstWhere('Agent', 'Ali Agent');
        $this->assertCount(3, $rows);
        $this->assertEquals(['G-1', '2027-01-01', 2000, 7.77, 155, 1845, 8.88, 178, 2178, 'Kartaga', 'N-700', 'Tasdiqlangan'], [$ali['Shartnoma raqami'], $ali['Shartnoma boshlangan'], $ali["Jami haq (so'm)"], $ali["Daromad solig'i (%)"],
            $ali["Daromad solig'i (so'm)"], $ali["Agentga (so'm)"], $ali['Ijtimoiy soliq (%)'], $ali["Ijtimoiy soliq (so'm)"], $ali["RIZQIMdan jami (so'm)"], $ali["To'lov yo'li"], $ali["To'lov raqami"], $ali["Ro'yxat holati"]]);
        $this->assertStringNotContainsString(substr($this->ali->phone, 4), json_encode($rows) ?: '', 'masked: finance sees no phones');
        $this->assertSame($rows, $this->sheet('month=2027-02'), 'without the rejected one');
        $this->assertCount(1, $this->sheet('month=2027-01'));
        $this->assertCount(3, $this->sheet("list_id={$rejected}"));
    }
}
