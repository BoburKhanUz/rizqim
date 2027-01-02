<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Enums\PlatformRole;
use App\Enums\StoreApplicationStage;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\Region;
use App\Models\Store;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** Boshqaruv markazi → Agentlar: inviting, blocking, and whose a place is. */
class AgentOfficeTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentLaunches;
    use RefreshDatabase;

    private string $root;

    /** @var list<array{string, string}> */
    private array $sms = [];

    private bool $smsWorks = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->root = $this->confirmedSession($this->makeMember());
        $this->setUpBots();
        $this->freezeSecond();
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $text) {
            $this->sms[] = [$phone, $text];

            return $this->smsWorks;
        });
    }

    private function office(string $method, string $path, array $data = [], ?string $token = null): TestResponse
    {
        return $this->adminJson($method, $path, $token ?? $this->root, $data);
    }

    private function newcomer(array $with = []): array
    {
        return ['name' => 'Malika Agent', 'phone' => '93 555 00 33', 'region_id' => $this->region->id, 'district_id' => $this->district->id, ...$with];
    }

    public function test_an_invitation_goes_to_the_agents_phone_and_is_shown_once(): void
    {
        $invited = $this->office('POST', '/agents', $this->newcomer());
        AgentContract::assertAnswers('admin.agents_invited', $invited);

        $agent = Agent::query()->sole();
        $link = $invited->json('data.invite_link');
        $this->assertMatchesRegularExpression('#^https://t\.me/NamunaAgentBot\?startapp=i_[A-Za-z0-9]{40}$#', $link);
        $this->assertSame([['+998935550033', "RIZQIM: siz agentlikka taklif qilindingiz. Havola bir marta ishlaydi, uni hech kimga bermang: {$link}"]], $this->sms);
        $this->assertSame(['+998935550033', hash('sha256', substr($link, -40))], [$agent->phone, $agent->invite_hash]);
        $this->assertEquals(now()->addHours(72), $agent->invite_expires_at);
        $this->assertSame(['Malika Agent', UserRole::AGENT, null], [$agent->user->name, $agent->user->role, $agent->user->phone]);

        // Nowhere else: not in the list, not in the audit log, which has no whole phone either
        $token = substr($link, -40);
        $this->assertStringNotContainsString($token, (string) $this->office('GET', '/agents')->assertOk()->getContent());
        $line = AuditLog::query()->where('action', 'admin.agents.invited')->sole();
        $this->assertSame($agent->user_id, $line->model_id);
        $all = (string) json_encode(AuditLog::query()->get()->toArray());
        $this->assertStringNotContainsString($token, $all);
        $this->assertStringNotContainsString('935550033', $all);

        AgentContract::assertAnswers('admin.agents_invited.409.agent_exists', $this->office('POST', '/agents', $this->newcomer(['name' => 'Yana biri', 'phone' => '+998 93 555-00-33'])));
        $this->assertSame([1, 1, 1], [Agent::query()->count(), User::query()->where('role', 'agent')->count(), count($this->sms)]);
    }

    /** The same person may do both: two accounts, and the restaurant's is as it was. Their phone is no place's staff from then on (PlaceStepsTest) */
    public function test_somebody_who_works_at_a_restaurant_may_be_invited(): void
    {
        $store = Store::create(['name' => 'Ular ishlaydigan', 'status' => 'active', 'is_active' => true]);
        $staff = User::factory()->create(['role' => UserRole::MANAGER, 'phone' => '+998935550033', 'store_id' => $store->id]);
        $before = $staff->refresh()->getAttributes();
        // The office is told, and may think twice
        $this->office('POST', '/agents', $this->newcomer())->assertCreated()->assertJsonPath('data.store_staff', true);
        $this->office('POST', '/agents/' . Agent::query()->value('id') . '/invite')->assertOk()->assertJsonPath('data.store_staff', true);
        User::factory()->create(['phone' => '+998935550034']);
        $this->office('POST', '/agents', $this->newcomer(['phone' => '93 555 00 34']))->assertCreated()->assertJsonPath('data.store_staff', false);
        Agent::query()->where('phone', '+998935550034')->delete();
        $agent = Agent::query()->sole();
        $this->assertSame([$before, '+998935550033', null], [$staff->refresh()->getAttributes(), $agent->phone, $agent->user->phone]);
        $this->assertNotSame($staff->id, $agent->user_id);
    }

    /** Nobody brings their own restaurant: the office gives its place to somebody else */
    public function test_an_agent_is_not_given_their_own_restaurant(): void
    {
        $from = $this->makeAgent();
        $to = $this->makeAgent();
        $store = Store::create(['name' => 'Ularniki', 'status' => 'pending', 'is_active' => false]);
        $own = User::factory()->create(['role' => UserRole::MANAGER, 'phone' => '+998935550071', 'telegram_id' => (string) $to->telegram_id, 'store_id' => $store->id]);
        $approved = tap($this->makeApplication(StoreApplicationStage::TRAINING))->update(['phone' => '+998935550098', 'store_id' => $store->id]);
        $written = tap($this->makeApplication(source: 'website'))->update(['phone' => $to->phone]);
        // A manager by another Telegram or none there: who they are is told by their customer's account, or by the agent's own number's
        $staffed = function (string $phone, array $with) {
            $store = Store::create(['name' => 'Xodimi agent', 'status' => 'pending', 'is_active' => false]);
            User::factory()->create(['role' => UserRole::MANAGER, 'phone' => $phone, 'store_id' => $store->id] + $with);

            return tap($this->makeApplication(StoreApplicationStage::TRAINING))->update(['phone' => '+998935550096', 'store_id' => $store->id]);
        };
        $byPhone = $staffed('+998935550072', ['telegram_id' => null]);
        User::factory()->create(['phone' => '+998935550072', 'telegram_id' => (string) $to->telegram_id]);
        $byTelegram = $staffed('+998935550073', ['telegram_id' => '70073']);
        User::factory()->create(['phone' => $to->phone, 'telegram_id' => '70073']);
        $places = [
            "its manager's phone, as a customer" => ['application_id' => $byPhone->id, 'owner_phone' => '+998935550096'],
            "its manager's Telegram, as a customer" => ['application_id' => $byTelegram->id, 'owner_phone' => '+998935550096'],
            'their phone' => ['owner_phone' => $to->phone],
            'their other number' => ['owner_phone' => $own->phone],
            'its staff' => ['work' => ['staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => $to->phone]]],
            'its application' => ['application_id' => $written->id, 'owner_phone' => '+998935550097'],
            'the store it has become' => ['application_id' => $approved->id, 'owner_phone' => '+998935550098'],
        ];
        $move = fn (array $uuids) => $this->office('POST', "/agents/{$from->id}/move-places", ['to_agent_id' => $to->id, 'place_uuids' => $uuids]);
        foreach ($places as $why => $with) {
            $place = $this->makePlace($from, $with);
            $other = $this->makePlace($from);
            $refused = $move([$other->uuid, $place->uuid]);
            AgentContract::assertAnswers('admin.agents_moved.409.own_place', $refused);
            $this->assertSame([$from->id, $from->id], [$place->refresh()->agent_id, $other->refresh()->agent_id], $why);
            $this->assertSame(1, $move([$other->uuid])->assertOk()->json('data.moved'), $why);
            $place->update(['released_at' => now(), 'release_reason' => 'given_up']);
        }
        $give = fn (Agent $agent) => $this->office('POST', "/store-applications/{$written->uuid}/agent", ['agent_id' => $agent->id]);
        AgentContract::assertAnswers('admin.application_given.409.own_place', $give($to));
        $give($from)->assertOk();
    }

    public function test_what_cannot_be_an_invitation(): void
    {
        $other = District::query()->create(['region_id' => Region::query()->create(['name_uz' => 'Begona viloyat'])->id, 'name_uz' => 'Begona tuman']);
        foreach (['phone' => '12345', 'name' => 'A', 'region_id' => 999999, 'district_id' => $other->id] as $field => $wrong) {
            $this->office('POST', '/agents', $this->newcomer([$field => $wrong]))->assertStatus(422)->assertJsonStructure(['errors' => [$field]]);
        }
        $this->assertSame(0, User::query()->where('role', 'agent')->count());
        // A whole region; and an SMS that did not go is said
        $this->smsWorks = false;
        $invited = $this->office('POST', '/agents', $this->newcomer(['district_id' => null]))->assertCreated();
        $this->assertSame([false, 'Agentlar viloyati'], [$invited->json('data.sms_sent'), $invited->json('data.agent.area')]);
        $this->assertStringContainsString('SMS ketmadi', $invited->json('message'));
    }

    public function test_a_new_link_kills_the_old_one_and_an_agent_who_works_gets_none(): void
    {
        $old = Str::after($this->office('POST', '/agents', $this->newcomer())->json('data.invite_link'), 'startapp=');
        $agent = Agent::query()->sole();

        $again = $this->office('POST', "/agents/{$agent->id}/invite");
        AgentContract::assertAnswers('admin.agents_invited_again', $again);

        AgentContract::assertAnswers('agents.session.403.invite_used', $this->enter($this->launch(7001, $old), 'test'));
        $this->enter($this->launch(7001, Str::after($again->json('data.invite_link'), 'startapp=')), 'test')->assertOk()->assertJsonPath('data.agent.id', $agent->id);
        AgentContract::assertAnswers('admin.agents_invited_again.409.already_joined', $this->office('POST', "/agents/{$agent->id}/invite"));
        $this->office('POST', '/agents/999999/invite')->assertNotFound();
    }

    public function test_a_blocked_agent_is_out_at_once_until_a_new_link_is_used(): void
    {
        $agent = $this->makeAgent();
        $place = $this->makePlace($agent);
        $token = $this->agentToken($agent);
        $me = function () use ($token): TestResponse {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->getJson('/api/v1/agents/me');
        };
        $me()->assertOk();

        $this->office('POST', "/agents/{$agent->id}/block")->assertStatus(422);
        AgentContract::assertAnswers('admin.agents_blocked', $this->office('POST', "/agents/{$agent->id}/block", ['reason' => 'Ishdan ketdi']));
        $me()->assertStatus(401);
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $agent->user_id)->count());
        // Nor with a token made in that very moment
        $this->agentJson($agent, 'GET', 'me')->assertStatus(401);
        AgentContract::assertAnswers('agents.session.403.blocked', $this->enter($this->launch($agent->telegram_id)));
        $this->assertSame($agent->id, $place->refresh()->agent_id);
        $this->office('POST', "/agents/{$agent->id}/invite")->assertStatus(409)->assertJsonPath('data.reason', 'blocked');
        // Once more changes nothing
        $this->office('POST', "/agents/{$agent->id}/block", ['reason' => 'Boshqa sabab'])->assertOk()->assertJsonPath('data.block_reason', 'Ishdan ketdi');
        Http::assertNothingSent();

        $back = $this->office('POST', "/agents/{$agent->id}/unblock", ['reason' => 'Ishga qaytdi']);
        AgentContract::assertAnswers('admin.agents_unblocked', $back);
        $this->assertSame('invited', $back->json('data.agent.state'));
        AgentContract::assertAnswers('agents.session.403.not_invited', $this->enter($this->launch($agent->telegram_id)));
        $start = Str::after($back->json('data.invite_link'), 'startapp=');
        $this->enter($this->launch(7005, $start))->assertOk()->assertJsonPath('data.needs_consent.version', 'test');
        $this->enter($this->launch(7005, $start), 'test')->assertOk()->assertJsonPath('data.agent.id', $agent->id);
        $this->assertSame(1, $agent->places()->count());
    }

    public function test_an_invited_agent_can_be_blocked_and_their_link_dies(): void
    {
        [$agent, $start] = $this->invitedAgent();
        $this->office('POST', "/agents/{$agent->id}/block", ['reason' => 'Adashib taklif qilindi'])->assertOk();
        AgentContract::assertAnswers('agents.session.403.invite_used', $this->enter($this->launch(7001, $start), 'test'));
        // The phone is free for another agent; then the blocked one cannot come back with it
        $this->office('POST', '/agents', $this->newcomer(['phone' => $agent->phone]))->assertCreated();
        AgentContract::assertAnswers('admin.agents_invited.409.agent_exists', $this->office('POST', "/agents/{$agent->id}/unblock", ['reason' => 'Qaytdi']));
        $this->assertNotNull($agent->refresh()->blocked_at);
        // An agent who works is not "unblocked" out of their Telegram
        $works = $this->makeAgent();
        $this->office('POST', "/agents/{$works->id}/unblock", ['reason' => 'Xato bosildi'])->assertStatus(409)->assertJsonPath('data.reason', 'already_joined');
        $this->assertNotNull($works->refresh()->telegram_id);
    }

    /** Their Telegram would still find the blocked one, and the new link would open nothing. */
    public function test_a_blocked_agent_who_worked_is_let_back_and_not_invited_anew(): void
    {
        $agent = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Ketdi']);
        $refused = $this->office('POST', '/agents', $this->newcomer(['phone' => $agent->phone]))->assertStatus(409)->assertJsonPath('data.reason', 'blocked');
        $this->assertStringContainsString('blokdan chiqaring', $refused->json('message'));
        $this->assertSame([1, 1, []], [Agent::query()->count(), User::query()->where('role', 'agent')->count(), $this->sms]);
        $this->office('POST', "/agents/{$agent->id}/unblock", ['reason' => 'Ishga qaytdi'])->assertOk();

        // Somebody else works with that phone by now: it is theirs, and nobody is to be unblocked
        $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'phone' => $agent->phone]);
        $this->office('POST', '/agents', $this->newcomer(['phone' => $agent->phone]))->assertStatus(409)->assertJsonPath('data.reason', 'agent_exists');
    }

    public function test_the_list_counts_places_and_masks_phones(): void
    {
        AgentContract::assertAnswers('admin.agents.empty', $this->office('GET', '/agents'));

        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Ketdi'], 'Bloklangan');
        [$invited] = $this->invitedAgent();
        $works = $this->makeAgent(name: 'Ishlaydi');
        $at = fn (StoreApplicationStage $stage, array $with = []) => tap($this->makeApplication($stage))->update($with)->id;
        $month = now('Asia/Tashkent')->startOfMonth();
        $this->makePlace($works);
        $this->makePlace($works, ['application_id' => $at(StoreApplicationStage::REVIEW), 'consent_at' => now(), 'submitted_at' => now()]);
        $this->makePlace($works, ['application_id' => $at(StoreApplicationStage::ACTIVE, ['activated_at' => $month->copy()->utc()])]);
        $this->makePlace($works, ['application_id' => $at(StoreApplicationStage::ACTIVE, ['activated_at' => $month->copy()->subSecond()->utc()])]);
        $this->makePlace($works, ['application_id' => $at(StoreApplicationStage::REJECTED)]);
        $this->makePlace($works, ['released_at' => now(), 'release_reason' => 'given_up']);
        $this->makePlace($blocked);
        $this->makePlace($blocked, ['application_id' => $at(StoreApplicationStage::TRAINING)]);
        $this->makePlace($blocked, ['application_id' => $at(StoreApplicationStage::ACTIVE)]);

        $list = $this->office('GET', '/agents');
        AgentContract::assertAnswers('admin.agents', $list);
        $this->assertSame([$works->id, $invited->id, $blocked->id], array_column($list->json('data.agents'), 'id'));
        $this->assertSame(['all' => 6, 'in_progress' => 2, 'open' => 2, 'opened_this_month' => 1], $list->json('data.agents.0.places'));
        $this->assertSame(['active' => 1, 'invited' => 1, 'blocked' => 1, 'waiting' => 1, 'unassigned' => 2], $list->json('data.totals'));
        // step() says the same
        $this->assertEquals(['open' => 2, 'released' => 2, 'draft' => 1, 'in_review' => 1], AgentPlace::countsOf($works->id));

        // (the superadmin sees phones; who may not see them reads the list with masked ones)
        $viewer = $this->confirmedSession($this->makeMember(PlatformRole::VIEWER));
        $this->assertStringContainsString('***', $this->office('GET', '/agents', token: $viewer)->assertOk()->json('data.agents.0.phone'));
        $this->office('POST', '/agents', $this->newcomer(), $viewer)->assertForbidden();
        $this->office('POST', "/agents/{$works->id}/block", ['reason' => 'sinov'], $viewer)->assertForbidden();
    }

    public function test_places_are_moved_with_their_history(): void
    {
        $from = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Ketdi']);
        $to = $this->makeAgent();
        $draft = $this->makePlace($from, ['name' => 'Birinchi']);
        $second = $this->makePlace($from, ['name' => 'Ikkinchi']);
        $open = $this->makePlace($from, ['application_id' => $this->makeApplication(StoreApplicationStage::ACTIVE)->id]);
        $gone = $this->makePlace($from, ['released_at' => now(), 'release_reason' => 'given_up']);
        $foreign = $this->makePlace($this->makeAgent());
        $move = fn (array $data, ?int $of = null) => $this->office('POST', '/agents/' . ($of ?? $from->id) . '/move-places', $data);

        $moved = $move(['to_agent_id' => $to->id, 'place_uuids' => [strtoupper($draft->uuid), $gone->uuid, $foreign->uuid]]);
        AgentContract::assertAnswers('admin.agents_moved', $moved);
        $this->assertSame(1, $moved->json('data.moved'));
        $this->assertSame([$to->id, $from->id, $from->id], [$draft->refresh()->agent_id, $second->refresh()->agent_id, $open->refresh()->agent_id]);
        $event = AgentPlaceEvent::query()->sole();
        $this->assertSame([AgentPlaceEventKind::MOVED, $from->id, ['to_agent_id' => $to->id, 'from_agent_id' => $from->id]], [$event->kind, $event->agent_id, array_replace(['to_agent_id' => null], $event->data)]);
        // The blocked one is not written to
        $this->assertSame([$to->telegram_id], Http::recorded()->map(fn (array $pair) => $pair[0]['chat_id'])->all());
        $this->agentJson($to, 'GET', "places/{$draft->uuid}")->assertOk();

        $this->assertSame(2, $move(['to_agent_id' => $to->id, 'all' => true])->assertOk()->json('data.moved'), 'the open one too');
        $this->assertSame(0, $move(['to_agent_id' => $to->id, 'all' => true])->assertOk()->json('data.moved'));

        AgentContract::assertAnswers('admin.agents_moved.409.target_not_active', $move(['to_agent_id' => $from->id, 'all' => true], $to->id));
        AgentContract::assertAnswers('admin.agents_moved.409.target_not_active', $move(['to_agent_id' => $to->id, 'all' => true], $to->id));
        AgentContract::assertAnswers('admin.agents_moved.409.target_not_active', $move(['to_agent_id' => 999999, 'all' => true]));
        $move(['to_agent_id' => $to->id])->assertStatus(422);
        $move(['to_agent_id' => $to->id, 'all' => true], 999999)->assertNotFound();
    }

    public function test_an_application_from_the_site_is_given_to_an_agent(): void
    {
        $agent = $this->makeAgent();
        $application = tap($this->makeApplication(source: 'website'))->update(['name' => str_repeat('Uzun nom ', 20), 'due_on' => now()->addDay()]);
        $give = fn (string $uuid, int $to) => $this->office('POST', "/store-applications/{$uuid}/agent", ['agent_id' => $to]);

        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id]);
        $give($application->uuid, $blocked->id)->assertStatus(409)->assertJsonPath('data.reason', 'target_not_active');
        $given = $give($application->uuid, $agent->id);
        AgentContract::assertAnswers('admin.application_given', $given);

        $place = AgentPlace::query()->sole();
        $this->assertSame([$agent->id, $application->id, 'canteen', 'Karim aka', '+998935550011'], [$place->agent_id, $place->application_id, $place->kind->value, $place->owner_name, $place->owner_phone]);
        $today = $this->agentJson($agent, 'GET', 'today')->assertOk();
        $this->assertSame([[$place->uuid, 'lead']], array_map(fn (array $row) => [$row['place']['uuid'], $row['why']], $today->json('data.go')));
        // The office did that, not the agent
        $this->assertSame([], $today->json('data.done_today'));
        $this->assertSame([$agent->telegram_id], Http::recorded()->map(fn (array $pair) => $pair[0]['chat_id'])->all());

        AgentContract::assertAnswers('admin.application_given.409.has_agent', $give($application->uuid, $agent->id));
        // Once it is given up it can be given again
        $place->update(['released_at' => now(), 'release_reason' => 'given_up']);
        $give($application->uuid, $this->makeAgent()->id)->assertOk();
        foreach ([StoreApplicationStage::REJECTED, StoreApplicationStage::ACTIVE, StoreApplicationStage::MENU] as $stage) {
            AgentContract::assertAnswers('admin.application_given.409.application_closed', $give($this->makeApplication($stage, 'website')->uuid, $agent->id));
        }
        $give((string) Str::uuid(), $agent->id)->assertNotFound();
        // Reopened after a refusal, with the restaurant it once made: there is nothing left for an agent to bring
        $reopened = $this->makeApplication(source: 'website');
        $reopened->forceFill(['store_id' => Store::create(['name' => 'Yashirin', 'status' => 'rejected', 'is_active' => false])->id])->save();
        $give($reopened->uuid, $agent->id)->assertStatus(409)->assertJsonPath('data.reason', 'application_closed');
    }
}
