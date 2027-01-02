<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Enums\StoreApplicationStage;
use App\Models\AuditLog;
use App\Models\StoreTask;
use App\Services\Audit\AuditRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** A launch of the agents' Mini App: Telegram's signature with their own bot's token, an invitation once, and nobody else. */
class AgentSessionTest extends TestCase
{
    use AgentFixtures;
    use AgentLaunches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->setUpBots();
        $this->freezeSecond();
    }

    public function test_an_invitation_is_used_after_the_consent_and_opens_the_app(): void
    {
        [$agent, $start] = $this->invitedAgent();
        $launch = $this->launch(7001, $start, user: ['username' => 'sardor_a']);

        AgentContract::assertAnswers('agents.session.needs_consent', $asked = $this->enter($launch));
        $this->assertSame('test', $asked->json('data.needs_consent.version'));
        $this->enter($launch, 'boshqa')->assertOk()->assertJsonPath('data.token', null);
        $this->assertNull($agent->refresh()->joined_at);
        Http::assertNothingSent();

        AgentContract::assertAnswers('agents.session', $in = $this->enter($launch, 'test'));
        $agent->refresh();
        $this->assertSame([7001, 'sardor_a', null, null, 'test'], [$agent->telegram_id, $agent->telegram_username, $agent->invite_hash, $agent->invite_expires_at, $agent->consent_version]);
        $this->assertEquals([now(), now(), now()], [$agent->joined_at, $agent->consent_at, $agent->last_seen_at]);
        $this->assertSame(now()->addHours(12)->toIso8601String(), $in->json('data.expires_at'));
        $this->assertSame(['id' => $agent->id, 'name' => 'Sardor Agent', 'area' => 'Agentlar tumani'], $in->json('data.agent'));
        $token = PersonalAccessToken::findToken($in->json('data.token'));
        $this->assertSame(['agents-app', $agent->user_id], [$token->name, $token->tokenable_id]);
        $this->assertEquals(now()->addHours(12), $token->expires_at);
        $this->app['auth']->forgetGuards();
        $this->withToken($in->json('data.token'))->getJson('/api/v1/agents/me')->assertOk();

        // The agent is greeted by their bot, the office hears who joined from its own
        $this->assertSame([['/botagentlar-boti/sendMessage', 7001], ['/botmijozlar-boti/sendMessage', '900']],
            Http::recorded()->map(fn (array $pair) => [parse_url($pair[0]->url(), PHP_URL_PATH), $pair[0]['chat_id']])->all());
        Http::assertSent(fn (Request $request) => str_contains($request['text'], 'Sardor Agent (Telegram: @sardor_a)'));
        $line = AuditLog::query()->where('action', 'agents.joined')->sole();
        $this->assertSame([$agent->user_id, $agent->user_id], [$line->user_id, $line->model_id]);
        $this->assertStringNotContainsString(substr($start, 2), (string) json_encode($line->getAttributes()));
    }

    public function test_the_next_launches_need_no_invitation(): void
    {
        $agent = $this->makeAgent(['last_seen_at' => null]);
        // Somebody else's link changes nothing: one Telegram account is one agent
        [$other, $start] = $this->invitedAgent();

        $this->enter($this->launch($agent->telegram_id, $start, user: ['username' => 'yangi_nom']))->assertOk()->assertJsonPath('data.agent.id', $agent->id);

        $this->assertSame('yangi_nom', $agent->refresh()->telegram_username);
        $this->assertEquals(now(), $agent->last_seen_at);
        $this->assertNotNull($other->refresh()->invite_hash);
        $this->assertSame(0, AuditLog::query()->where('action', 'agents.joined')->count());
        Http::assertNothingSent();
    }

    public function test_a_changed_agreement_is_asked_again(): void
    {
        $agent = $this->makeAgent(['consent_version' => 'eski']);
        $launch = $this->launch($agent->telegram_id);
        $this->enter($launch)->assertOk()->assertJsonPath('data.token', null)->assertJsonPath('data.needs_consent.version', 'test');
        $this->enter($launch, 'eski')->assertJsonPath('data.token', null);
        $this->assertNotNull($this->enter($launch, 'test')->assertOk()->json('data.token'));
        $this->assertSame('test', $agent->refresh()->consent_version);
    }

    public function test_who_may_not_enter(): void
    {
        [, $used] = $this->invitedAgent();
        $this->assertNotNull($this->enter($this->launch(7001, $used), 'test')->json('data.token'));
        [, $expired] = $this->invitedAgent(['invite_expires_at' => now()->subSecond()]);
        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id]);

        AgentContract::assertAnswers('agents.session.403.not_invited', $this->enter($this->launch(7002)));
        AgentContract::assertAnswers('agents.session.403.not_invited', $this->enter($this->launch(7002, 'kampaniya')));
        // Forwarded to somebody else after it was used
        AgentContract::assertAnswers('agents.session.403.invite_used', $this->enter($this->launch(7002, $used), 'test'));
        AgentContract::assertAnswers('agents.session.403.invite_expired', $this->enter($this->launch(7002, $expired), 'test'));
        AgentContract::assertAnswers('agents.session.403.blocked', $this->enter($this->launch($blocked->telegram_id), 'test'));
        // Nor by a link that opens nothing
        foreach ([$used, $expired] as $dead) {
            AgentContract::assertAnswers('agents.session.403.blocked', $this->enter($this->launch($blocked->telegram_id, $dead), 'test'));
        }
        $this->assertNotNull($blocked->refresh()->telegram_id);
    }

    /** A new number, the same Telegram (docs/OPERATIONS.md, 59.4): the office has invited them anew, the blocked row lets the account go */
    public function test_a_blocked_agent_comes_back_by_a_new_invitation(): void
    {
        $former = $this->makeAgent(['telegram_username' => 'eski', 'blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Telefoni'], 'Eski Agent');
        [$agent, $start] = $this->invitedAgent();
        $launch = $this->launch($telegram = (int) $former->telegram_id, $start, user: ['username' => 'sardor_a']);

        // The agreement first, and nothing is changed by asking
        AgentContract::assertAnswers('agents.session.needs_consent', $this->enter($launch));
        $this->assertSame($telegram, $former->refresh()->telegram_id);
        $this->enter($launch, 'test')->assertOk()->assertJsonPath('data.agent.id', $agent->id);

        $this->assertSame([$telegram, null], [$agent->refresh()->telegram_id, $agent->invite_hash]);
        $this->assertSame([null, null, null, null, null], array_values($former->refresh()->only(['telegram_id', 'telegram_username', 'joined_at', 'consent_at', 'consent_version'])));
        $this->assertSame(['blocked', 'Telefoni'], [$former->state()->value, $former->block_reason]);
        // A link that was passed on is noticed
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '900' && str_contains($request['text'], "bloklangan agentniki edi: Eski Agent"));
        $this->assertSame($former->id, AuditLog::query()->where('action', 'agents.joined')->sole()->payload_json['former_agent_id'] ?? null);
        // The next launch is the new one's; the old number is still no restaurant's
        $this->enter($this->launch($telegram))->assertOk()->assertJsonPath('data.agent.id', $agent->id);
        $this->assertTrue(Agent::hasPhone($former->phone));
        $this->assertTrue(Agent::hasPhone($agent->phone));
    }

    /** Without the superadmins' chat there is still a task, as "Bu men emasman" makes one */
    public function test_the_office_has_a_task_about_a_blocked_agents_account(): void
    {
        config(['services.telegram.superadmin_chat_id' => null]);
        $former = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id], 'Eski Agent');
        [$agent, $start] = $this->invitedAgent();
        $this->enter($this->launch((int) $former->telegram_id, $start), 'test')->assertOk()->assertJsonPath('data.agent.id', $agent->id);

        $task = StoreTask::query()->sole();
        $this->assertSame("Agent Sardor Agent bloklangan agent Eski Agentning Telegram hisobi bilan kirdi. Havola birovga o'tmaganini tekshiring", $task->title);
        $this->assertSame([$agent->invited_by, null], [$task->assignee_id, $task->done_at]);
        // It hangs on a closed application, which keeps no whole phone
        $this->assertSame([StoreApplicationStage::REJECTED, 'agent'], [$task->application->stage, $task->application->source]);
        $this->assertSame(AuditRedactor::maskPhone($agent->phone), $task->application->phone);

        // Anybody else's first launch makes none
        [, $start] = $this->invitedAgent();
        $this->enter($this->launch(7001, $start), 'test')->assertOk();
        $this->assertSame(1, StoreTask::query()->count());
    }

    /** One who had worked and was let back is no new number: their link is theirs alone */
    public function test_a_blocked_account_does_not_take_over_an_agent_who_has_places(): void
    {
        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id]);
        [$agent, $start] = $this->invitedAgent();
        $place = $this->makePlace($agent);
        $launch = $this->launch($telegram = (int) $blocked->telegram_id, $start);
        foreach ([null, 'test'] as $accepted) {
            AgentContract::assertAnswers('agents.session.403.blocked', $this->enter($launch, $accepted));
        }
        $this->assertSame([$telegram, null], [$blocked->refresh()->telegram_id, $agent->refresh()->telegram_id]);
        $this->assertNotNull($agent->invite_hash);
        // Given up long ago it is theirs all the same
        $place->update(['released_at' => now(), 'release_reason' => 'given_up']);
        $this->enter($launch, 'test')->assertForbidden();
        // Their own Telegram opens it
        $this->enter($this->launch(7001, $start), 'test')->assertOk()->assertJsonPath('data.agent.id', $agent->id);
    }

    public function test_only_a_launch_of_the_agents_own_bot_counts(): void
    {
        $agent = $this->makeAgent();
        $id = $agent->telegram_id;
        $own = $this->launch($id);
        foreach ([
            $this->launch($id, bot: 'mijozlar-boti'),
            $this->launch($id, at: time() - 601),
            str_replace('Sinov', 'Boshqa', $own),
            $own . '&start_param=i_' . str_repeat('a', 40),
            'hash[]=1&auth_date=' . time(),
            'mock_user=1',
            'x',
            $this->launch(0),
            $this->launch(1, user: ['id' => '12x']),
        ] as $forged) {
            AgentContract::assertAnswers('agents.session.422.launch_invalid', $this->enter($forged));
        }
        config(['services.agent_telegram.bot_token' => null]);
        AgentContract::assertAnswers('agents.session.422.launch_invalid', $this->enter($this->launch($id, bot: '')));
        $this->assertSame(0, PersonalAccessToken::query()->count());

        // And ours does not sign in to the customers' app
        config(['services.telegram.bot_username' => 'NamunaBot']);
        foreach (['NamunaBot', 'NamunaAgentBot'] as $bot) {
            $answer = $this->postJson('/api/v1/auth/telegram', ['initData' => $own, 'bot_username' => $bot]);
            $this->assertContains($answer->getStatusCode(), [401, 404], (string) $answer->getContent());
        }
    }

    public function test_launches_of_one_telegram_account_are_counted_after_the_signature(): void
    {
        config(['agents.limits.session_per_minute_telegram' => 2]);
        $agent = $this->makeAgent();
        foreach (range(1, 4) as $ignored) {
            $this->enter($this->launch($agent->telegram_id, bot: 'mijozlar-boti'))->assertStatus(422);
        }
        $this->enter($this->launch($agent->telegram_id))->assertOk();
        $this->enter($this->launch($agent->telegram_id))->assertOk();
        $this->enter($this->launch($agent->telegram_id))->assertStatus(429);
        $this->enter($this->launch($this->makeAgent()->telegram_id))->assertOk();
    }
}
