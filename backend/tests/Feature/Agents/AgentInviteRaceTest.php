<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\People\AgentInvitation;
use App\Domain\Agents\People\AgentOffice;
use App\Domain\Agents\People\AgentSignIn;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fleet\FleetRaces;
use Tests\TestCase;

/** Two connections at once: a link lets one person in, one Telegram account is one agent, one phone one invitation. */
class AgentInviteRaceTest extends TestCase
{
    use AgentFixtures;
    use AgentLaunches;
    use FleetRaces;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces(function () {
            $this->setUpAgents();
            $this->setUpBots();
        });
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturn(true);
    }

    protected function tearDown(): void
    {
        if (isset($this->office)) {
            $this->withoutAuditLogGuard(fn () => DB::table('audit_logs')->where('action', 'like', 'agents.%')->delete());
            AgentPlaceEvent::query()->delete();
            AgentPlace::query()->delete();
            Agent::query()->delete();
            $users = User::query()->where('role', 'agent')->pluck('id')->push($this->office->id);
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $users)->delete();
            User::query()->whereKey($users)->forceDelete();
            $this->district->delete();
            $this->region->delete();
        }
        $this->tearDownRaces();
        parent::tearDown();
    }

    private function in(string $launch): string
    {
        try {
            return 'agent ' . app(AgentSignIn::class)->enter($launch, 'test')['agent']['id'];
        } catch (AgentRefusal $refusal) {
            return $refusal->reason->value;
        }
    }

    public function test_one_link_lets_one_person_in(): void
    {
        [$agent, $start] = $this->invitedAgent();
        $results = $this->race(2, fn (int $i) => $this->in($this->launch(8001 + $i, $start)), fn () => Agent::query()->whereKey($agent->id)->lockForUpdate()->first());
        sort($results);
        $this->assertSame(["agent {$agent->id}", 'invite_used'], $results);
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $agent->user_id)->count());
    }

    public function test_the_same_launch_sent_twice_lets_the_same_person_in_twice(): void
    {
        [$agent, $start] = $this->invitedAgent();
        $launch = $this->launch(8001, $start);
        $this->assertSame(["agent {$agent->id}", "agent {$agent->id}"], $this->race(2, fn () => $this->in($launch), fn () => Agent::query()->whereKey($agent->id)->lockForUpdate()->first()));
    }

    public function test_one_telegram_account_with_two_links_is_one_agent(): void
    {
        $links = [$this->invitedAgent(), $this->invitedAgent()];
        $results = $this->race(2, fn (int $i) => $this->in($this->launch(8001, $links[$i][1])), fn () => Agent::query()->lockForUpdate()->get());
        $this->assertSame($results[0], $results[1]);
        $this->assertStringStartsWith('agent ', $results[0]);
        $this->assertSame(1, Agent::query()->whereNotNull('joined_at')->count());
    }

    public function test_one_phone_is_invited_once_and_leaves_no_account_behind(): void
    {
        $results = $this->race(2, function () {
            try {
                app(AgentOffice::class)->invite('Yangi Agent', '+998935550044', $this->region->id, null, $this->office);

                return 'invited';
            } catch (AgentRefusal $refusal) {
                return $refusal->reason->value;
            }
        }, fn () => $this->phoneHeld(), 300_000);
        sort($results);
        $this->assertSame(['agent_exists', 'invited'], $results);
        $this->assertSame([1, 1], [Agent::query()->count(), User::query()->where('role', 'agent')->count()]);
    }

    /** Both wait for a row with the same phone, which then goes. */
    private function phoneHeld(): void
    {
        $agent = $this->makeAgent(['phone' => '+998935550044', ...AgentInvitation::make()->columns()]);
        $user = $agent->user;
        $agent->delete();
        $user->forceDelete();
    }
}
