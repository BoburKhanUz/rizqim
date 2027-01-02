<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Pay\AgentPayoutApprovalSource;
use App\Domain\Agents\Pay\AgentPayoutPresenter;
use App\Domain\Agents\Pay\AgentPayouts;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Admin\Attention\AttentionCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** Who approves what the agents are paid: a superadmin who neither made the list nor wrote a correction in it. */
class AgentPayoutRightsTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOffice;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayOffice();
        $this->travelTo(Carbon::parse('2027-02-17 10:00', 'Asia/Tashkent'));
    }

    public function test_every_pair_of_maker_corrector_and_approver(): void
    {
        $contract = $this->makeContract($this->makeAgent());
        $people = ['finance' => $this->makeMember(PlatformRole::FINANCE), 'finance 2' => $this->makeMember(PlatformRole::FINANCE), 'super' => $this->makeMember(), 'super 2' => $this->makeMember()];
        $seen = [];
        foreach ($people as $maker => $makes) {
            foreach ([null, ...array_keys($people)] as $corrector) {
                foreach ($people as $approver => $approves) {
                    $expected = match (true) {
                        $approver === $maker => 'four_eyes',
                        $approver === $corrector => 'own_correction',
                        str_starts_with($approver, 'finance') => 'superadmin_only',
                        default => 'approved',
                    };
                    DB::beginTransaction();
                    $this->makeEntry($contract, AgentEntryKind::FLOOR, '1000', '2027-02-10');
                    if ($corrector !== null) {
                        $this->makeEntry($contract, AgentEntryKind::CORRECTION, '-10', '2027-02-10', with: ['created_by' => $people[$corrector]->id]);
                    }
                    $list = app(AgentPayouts::class)->make($makes);
                    $said = app(AgentPayoutPresenter::class)->list($list, $approves)['approve_why_not']['reason'] ?? 'approved';
                    try {
                        $got = app(AgentPayouts::class)->approve($list->id, $approves)->state->value;
                    } catch (AgentRefusal $refusal) {
                        $got = $refusal->reason->value;
                    }
                    $case = "{$maker} makes, " . ($corrector ?? 'nobody') . " corrects, {$approver} approves";
                    $this->assertSame([$expected, $expected], [$got, $said], $case);
                    $this->assertSame($expected === 'approved' ? 'approved' : 'pending', AgentPayoutList::query()->sole()->state->value, $case);
                    $seen[$expected] = ($seen[$expected] ?? 0) + 1;
                    DB::rollBack();
                }
            }
        }
        $this->assertEquals(['four_eyes' => 20, 'own_correction' => 12, 'superadmin_only' => 24, 'approved' => 24], $seen);
    }

    /** A correction that waits for a later list is not in this one. */
    public function test_only_a_correction_in_the_list_counts(): void
    {
        $contract = $this->makeContract($this->makeAgent());
        $boss = $this->makeMember();
        $this->makeEntry($contract, AgentEntryKind::FLOOR, '1000', '2027-02-10');
        $this->makeEntry($contract, AgentEntryKind::CORRECTION, '10', '2027-02-17', with: ['created_by' => $boss->id]);
        $list = app(AgentPayouts::class)->make($this->makeMember(PlatformRole::FINANCE));
        $this->assertSame('approved', app(AgentPayouts::class)->approve($list->id, $boss)->state->value);
    }

    /** Under another account, with an account of theirs between the two, or beside others: nobody approves their own pay. They may make the list. */
    public function test_nobody_approves_a_list_with_their_own_pay(): void
    {
        $agent = $this->makeAgent();
        $contracts = [$this->makeContract($agent), $this->makeContract($this->makeAgent())];
        $member = fn (array $with) => tap($this->makeMember(), fn (User $user) => $user->forceFill($with)->save());
        $customer = new User();
        $customer->forceFill(['name' => 'Mijoz', 'role' => UserRole::CUSTOMER, 'phone' => '+998935550091', 'telegram_id' => (string) $agent->telegram_id])->save();
        $finance = $this->makeMember(PlatformRole::FINANCE);
        $super = $this->makeMember();
        foreach (['Telegram' => ['telegram_id' => (string) $agent->telegram_id], 'phone' => ['phone' => str_replace('+', '', $agent->phone)], 'the phone of an account with their Telegram' => ['phone' => '+998935550091']] as $by => $with) {
            DB::beginTransaction();
            array_map(fn ($contract) => $this->makeEntry($contract, AgentEntryKind::FLOOR, '1000', '2027-02-10'), $contracts);
            if ($by !== 'phone') {
                User::query()->whereKey($customer->id)->update(['telegram_id' => $by === 'Telegram' ? null : (string) $agent->telegram_id]);
            }
            $boss = $member($with);
            $list = app(AgentPayouts::class)->make($finance);
            $this->assertSame('own_pay', app(AgentPayoutPresenter::class)->list($list, $boss)['approve_why_not']['reason'] ?? null, $by);
            try {
                app(AgentPayouts::class)->approve($list->id, $boss);
                $this->fail($by);
            } catch (AgentRefusal $refusal) {
                $this->assertSame('own_pay', $refusal->reason->value);
            }
            $this->assertSame('approved', app(AgentPayouts::class)->approve($list->id, $super)->state->value);
            DB::rollBack();
        }
        // A list without them is theirs to approve, and one with them is theirs to make
        $boss = $member(['telegram_id' => (string) $contracts[1]->agent->telegram_id]);
        $this->makeEntry($contracts[0], AgentEntryKind::FLOOR, '1000', '2027-02-10');
        $this->assertSame('approved', app(AgentPayouts::class)->approve(app(AgentPayouts::class)->make($finance)->id, $boss)->state->value);
        $this->travelTo(Carbon::parse('2027-03-02 10:00', 'Asia/Tashkent'));
        $this->makeEntry($contracts[1], AgentEntryKind::FLOOR, '1000', '2027-02-20');
        $id = app(AgentPayouts::class)->make($finance)->id;
        AgentContract::assertAnswers('admin.agent_pay_list_approved.403.own_pay', $this->payJson("/agent-pay/lists/{$id}/approve", $this->confirmedSession($boss)));
        app(AgentPayouts::class)->reject($id, $finance, 'Sinov');
        $this->assertSame('pending', app(AgentPayouts::class)->make($boss)->state->value);
    }

    public function test_the_refusals_over_the_api(): void
    {
        $contract = $this->makeContract($this->makeAgent());
        [$maker, $boss, $corrector] = [$this->makeMember(PlatformRole::FINANCE), $this->makeMember(), $this->makeMember()];
        $this->makeEntry($contract, AgentEntryKind::FLOOR, '1000', '2027-02-10');
        $this->makeEntry($contract, AgentEntryKind::CORRECTION, '10', '2027-02-10', with: ['created_by' => $corrector->id]);
        $makerToken = $this->confirmedSession($maker);
        $id = $this->payJson('/agent-pay/lists', $makerToken)->assertCreated()->json('data.id');
        $approve = fn (string $token) => $this->payJson("/agent-pay/lists/{$id}/approve", $token);
        AgentContract::assertAnswers('admin.agent_pay_list_approved.403.four_eyes', $approve($makerToken));
        AgentContract::assertAnswers('admin.agent_pay_list_approved.403.own_correction', $approve($this->confirmedSession($corrector)));
        $other = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        AgentContract::assertAnswers('admin.agent_pay_list_approved.403.superadmin_only', $approve($other));
        AgentContract::assertAnswers('admin.agent_pay_list.not_superadmin', $shown = $this->adminJson('GET', "/agent-pay/lists/{$id}", $other));
        $this->assertSame('superadmin_only', $shown->json('data.approve_why_not.reason'));

        // The second factor again, a superadmin's too
        $approve($this->signIn($boss))->assertStatus(403)->assertJsonPath('code', 'reauth_required');
        $bossToken = $this->confirmedSession($boss);
        $this->assertNull($this->adminJson('GET', "/agent-pay/lists/{$id}", $bossToken)->json('data.approve_why_not'));
        $approve($bossToken)->assertOk();
        // Once more from the same person: the same answer. From another: decided
        $approve($bossToken)->assertOk()->assertJsonPath('data.decided_by.id', $boss->id);
        $approve($this->confirmedSession($corrector))->assertStatus(409)->assertJsonPath('code', 'list_decided');
        $this->assertSame(1, \App\Models\AuditLog::query()->where('action', 'admin.agents.payouts.approved')->count());
    }

    public function test_a_list_that_waits_is_on_the_superadmins_today_alone(): void
    {
        $groups = fn (User $member) => collect(app(AttentionCollector::class)->collect($member, 5))->where('kind', 'agent_payout_approval')->values()->all();
        [$boss, $maker] = [$this->makeMember(), $this->makeMember(PlatformRole::FINANCE)];
        $this->assertSame([], $groups($boss));
        $this->makeEntry($this->makeContract($this->makeAgent()), AgentEntryKind::FLOOR, '1000', '2027-02-10');
        $list = app(AgentPayouts::class)->make($maker);
        $this->assertSame([1, "/agents?tab=pay&list={$list->id}"], [($group = $groups($boss)[0])['count'], $group['items'][0]['href']]);
        $this->assertStringContainsString($maker->name, (string) $group['items'][0]['subtitle']);
        $this->assertSame([], $groups($maker));
        $asked = 0;
        config(['agents.enabled' => false]);
        DB::listen(function () use (&$asked) {
            $asked++;
        });
        $this->assertSame([['count' => 0, 'items' => []], 0], [app(AgentPayoutApprovalSource::class)->collect(5), $asked]);
        config(['agents.enabled' => true]);
        app(AgentPayouts::class)->approve($list->id, $boss);
        $this->assertSame([], $groups($boss));
    }
}
