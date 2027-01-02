<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Enums\PlatformRole;
use App\Enums\StoreApplicationStage;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Jobs\SendTelegramRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** The office's two answers to a place: the restaurant is made, whole and hidden, or the agent gets it back. */
class ApproveTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;
    use SentPlaces;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([SendTelegramRequest::class]);
        $this->prepareSentPlaces();
    }

    public function test_the_restaurant_is_made_whole_cash_only_and_hidden(): void
    {
        config(['services.telegram.bot_token' => '1:token']);
        User::forceCreate(['name' => 'Superadmin', 'role' => UserRole::SUPER_ADMIN->value, 'telegram_id' => '9001']);
        $agent = $this->makeAgent();
        $place = $this->sentPlace($agent);
        $answer = $this->approve($place, $this->confirmedSession($this->makeMember(PlatformRole::SALES)), ['name' => 'Karim oshxonasi', 'address' => "To'g'ri ko'cha, 7", 'tin' => '305 123 456']);
        AgentContract::assertAnswers('admin.agent_place_approved', $answer);

        $store = Store::query()->findOrFail($answer->json('data.store_id'));
        $this->assertSame([StoreStatus::PENDING, false, 'Karim oshxonasi', '305123456', '"SINOV TAOM" MCHJ'], [$store->status, (bool) $store->is_active, $store->name, $store->tin, $store->legal_name]);
        $this->assertSame(['cash'], array_values(array_filter(Store::PAYMENT_PROVIDERS, fn (string $method) => $store->payment_settings[$method]['enabled'])));
        $this->assertEquals([true, true, 12000], [$store->payment_settings['delivery_enabled'], $store->payment_settings['pickup_enabled'], $store->payment_settings['delivery_fee']]);
        $branch = Branch::query()->where('store_id', $store->id)->sole();
        $this->assertEquals([$this->district->id, $this->region->id, "To'g'ri ko'cha, 7", $place->lat], [$branch->district_id, $branch->region_id, $branch->address, (float) $branch->latitude]);
        $this->assertSame(['Choy' => ['Standart', '3000.00'], 'Osh' => ['Standart', '35000.00']], Product::query()->where('store_id', $store->id)->where('status', 'active')->with('variants')->get()
            ->mapWithKeys(fn (Product $dish) => [$dish->name => [$dish->variants->sole()->name, (string) $dish->variants->sole()->price]])->sortKeys()->all());
        $owner = User::query()->where('store_id', $store->id)->where('role', 'owner')->sole();
        $manager = User::query()->where('store_id', $store->id)->where('role', 'manager')->sole();
        $this->assertSame([$place->owner_phone, 'Karim aka'], [StaffPhoneLoginService::loginPhone($owner), $owner->name]);
        $this->assertSame([$place->work['staff']['phone'], 'Dilnoza', $branch->id], [StaffPhoneLoginService::loginPhone($manager), $manager->name, $manager->branch_id]);
        $this->assertSame([true, true], [Features::enabledFor(Features::PARTNER_APP, $store), Features::enabledFor(Features::SELF_DELIVERY, $store)]);

        $place->refresh();
        $this->assertSame([AgentPlaceStep::APPROVED, StoreApplicationStage::TRAINING, 'Karim oshxonasi'], [$place->step(), $place->application->stage, $place->application->name]);
        $this->assertSame(['approved'], $place->events->map(fn ($event) => $event->kind->value)->all());
        $audit = AuditLog::query()->where('action', 'admin.agents.place_approved')->sole();
        $this->assertSame($store->id, (int) $audit->store_id);

        // The owner's link: one SMS to them, and nowhere an agent or a log could read it
        $link = 'invite_' . $owner->telegram_invite_token;
        $this->assertSame([$place->owner_phone], array_column($this->sms, 0));
        $this->assertStringContainsString($link, $this->sms[0][1]);
        $seen = $answer->getContent() . $this->agentJson($agent, 'GET', "places/{$place->uuid}")->getContent() . json_encode($audit->getAttributes()) . json_encode($place->events()->get());
        $this->assertStringNotContainsString('invite_', $seen);
        Queue::assertPushed(SendTelegramRequest::class, fn (SendTelegramRequest $job) => $job->params['chat_id'] === '9001');
        Queue::assertNotPushed(SendTelegramRequest::class, fn (SendTelegramRequest $job) => (string) ($job->params['chat_id'] ?? '') === (string) $agent->telegram_id && str_contains((string) json_encode($job->params), 'invite_'));
        $this->assertStringNotContainsString('SMS', $answer->json('message'));
    }

    /** Sent before the fee was asked for: nobody has said that it delivers for nothing */
    public function test_a_place_that_delivers_for_nobody_knows_how_much_goes_back(): void
    {
        $token = $this->confirmedSession($this->makeMember());
        $place = $this->sentPlace($this->makeAgent(), work: ['delivery_fee' => null]);
        $this->approve($place, $token)->assertStatus(422)->assertJsonPath('code', 'incomplete');
        $this->assertSame(0, Store::query()->count());
        $free = $this->sentPlace($this->makeAgent(), work: ['delivery_fee' => '0.00']);
        $this->approve($free, $token)->assertOk();
        $this->assertSame(0, $this->storeOf($free)->payment_settings['delivery_fee']);
    }

    /** The manager's account has them from now on: the place keeps no copy, for nobody to read or to forget to erase */
    public function test_the_staffs_name_and_phone_leave_the_place_with_the_approval(): void
    {
        $agent = $this->makeAgent();
        $place = $this->approvedPlace($agent);
        $this->assertEquals(['self' => false, 'name' => null, 'phone' => null], $place->work['staff']);
        $answer = $this->agentJson($agent, 'GET', "places/{$place->uuid}")->assertOk();
        $this->assertStringNotContainsString('+99893700', (string) $answer->getContent());
        // Whom to teach the agent is still told, and the office whom it has called about
        $this->assertSame('Dilnoza', $answer->json('data.checks.alarm.staff_name'));
        $staff = $this->adminJson('GET', "/agent-places/{$place->uuid}", $this->signIn($this->makeMember()))->json('data.facts.staff');
        $this->assertSame(['Dilnoza', null, true], [$staff['name'], $staff['phone'], $staff['ok']]);
    }

    public function test_an_owner_who_works_alone_and_gives_orders_out_at_the_door(): void
    {
        $place = $this->sentPlace($this->makeAgent(), work: ['delivery' => false, 'delivery_fee' => null, 'staff' => ['self' => true, 'name' => null, 'phone' => null]]);
        $this->smsWorks = false;
        $answer = $this->approve($place, $this->confirmedSession($this->makeMember()))->assertOk();
        // The restaurant is made all the same, and the office knows what is left to do
        $this->assertStringContainsString('SMS bilan ketmadi', $answer->json('message'));
        $this->assertStringNotContainsString('invite_', (string) $answer->getContent());
        $store = Store::query()->findOrFail($answer->json('data.store_id'));
        $this->assertSame(['owner'], User::query()->where('store_id', $store->id)->pluck('role')->map(fn ($role) => $role->value)->all());
        $this->assertEquals([false, true, 0], [$store->payment_settings['delivery_enabled'], $store->payment_settings['pickup_enabled'], $store->payment_settings['delivery_fee']]);
        $this->assertSame([true, false], [Features::enabledFor(Features::PARTNER_APP, $store), Features::enabledFor(Features::SELF_DELIVERY, $store)]);
    }

    public function test_every_refusal_leaves_nothing_behind(): void
    {
        $agent = $this->makeAgent();
        $token = $this->confirmedSession($this->makeMember());
        $place = $this->sentPlace($agent);
        $counts = fn () => [Store::query()->count(), User::query()->count(), Product::query()->count()];
        $before = $counts();

        AgentContract::assertAnswers('admin.agent_place_approved.422.not_called', $this->approve($place, $token, ['called' => false]));
        foreach (['12345678', '30512345a', '3051234567'] as $tin) {
            AgentContract::assertAnswers('admin.agent_place_approved.422.tin_invalid', $this->approve($place, $token, ['tin' => $tin]));
        }
        AgentContract::assertAnswers('admin.agent_place_approved.409.version_changed', $this->approve($place, $token, ['version' => $place->version + 1]));
        $this->approve($place, $token, ['district_id' => 999_999_999])->assertJsonValidationErrors('district_id');
        $this->adminJson('POST', '/agent-places/0198c0de-0000-4000-8000-00000000dead/approve', $token, ['version' => 1, 'called' => true, 'tin' => '305123456', 'legal_name' => 'X MCHJ'])->assertNotFound();

        // Somebody else's account on the owner's phone
        $taken = User::query()->create(['name' => 'Boshqa', 'role' => UserRole::OWNER, 'phone' => $place->owner_phone]);
        AgentContract::assertAnswers('admin.agent_place_approved.409.owner_phone_taken', $this->approve($place, $token));
        $taken->forceFill(['role' => UserRole::CASHIER])->save();
        AgentContract::assertAnswers('admin.agent_place_approved.409.owner_phone_employee', $this->approve($place, $token));
        $this->assertSame([$before[0], $before[1] + 1, $before[2]], $counts());
        $this->assertSame([AgentPlaceStep::IN_REVIEW, null, 0], [$place->refresh()->step(), $place->tin, $place->events()->count()]);

        // The office says it is the same person
        $this->approve($place, $token, ['owner_is_employee' => true])->assertOk();
        AgentContract::assertAnswers('admin.agent_place_approved.409.not_in_review', $this->approve($place, $token));
        foreach ([['consent_at' => now(), 'submitted_at' => null, 'application_id' => null], ['released_at' => now(), 'release_reason' => AgentPlaceRelease::OFFICE]] as $with) {
            $this->approve($this->sentPlace($agent, $with), $token)->assertStatus(409)->assertJsonPath('code', 'not_in_review');
        }
    }

    /** Invited after the place was sent, or the place was written past the app */
    public function test_no_agent_becomes_a_restaurants_staff_or_owner(): void
    {
        $token = $this->confirmedSession($this->makeMember());
        $place = $this->sentPlace($this->makeAgent());
        $former = $this->makeAgent(['phone' => $place->work['staff']['phone'], 'blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'x']);
        $before = User::query()->count();
        AgentContract::assertAnswers('admin.agent_place_approved.409.agent_phone', $this->approve($place, $token));
        $former->update(['phone' => $place->owner_phone]);
        $this->approve($place, $token)->assertStatus(409)->assertJsonPath('code', 'agent_phone');
        $this->assertSame([$before, 0, AgentPlaceStep::IN_REVIEW], [User::query()->count(), Store::query()->count(), $place->refresh()->step()]);
        $former->update(['phone' => '+998930000009']);
        // Another number, whose Telegram is the agent's
        $second = User::factory()->create(['phone' => $place->owner_phone, 'telegram_id' => (string) $former->telegram_id]);
        $this->approve($place, $token)->assertStatus(409)->assertJsonPath('code', 'agent_phone');
        $second->update(['phone' => $place->work['staff']['phone']]);
        $this->approve($place, $token)->assertStatus(409)->assertJsonPath('code', 'agent_phone');
        $second->delete();
        $this->approve($place, $token)->assertOk();
    }

    public function test_the_same_restaurant_is_not_made_twice(): void
    {
        $token = $this->confirmedSession($this->makeMember());
        $first = $this->sentPlace($this->makeAgent());
        $store = (int) $this->approve($first, $token)->assertOk()->json('data.store_id');

        $there = ['lat' => $first->lat, 'lng' => $first->lng];
        $same = fn (string $tin, array $with) => $this->approve($this->sentPlace($this->makeAgent(), $with), $token, ['tin' => $tin]);
        // The name on the same doorstep, the taxpayer there, the taxpayer by that name
        foreach ([['306000001', $there + ['name' => mb_strtoupper($first->name)]], ['305123456', $there], ['305123456', ['name' => $first->name]]] as [$tin, $with]) {
            $refused = $same($tin, $with);
            AgentContract::assertAnswers('admin.agent_place_approved.409.duplicate', $refused);
            $refused->assertJsonPath('data.store.id', $store);
        }
        // One thing alone is for the office to look at, not a refusal: a neighbour, and a second restaurant of one owner
        $same('306000002', $there)->assertOk();
        $same('305123456', [])->assertOk();

        // Made by hand out of the same application
        $place = $this->sentPlace($this->makeAgent());
        $byHand = (int) Store::create(['name' => "Qo'lda yaratilgan"])->id;
        $place->application->forceFill(['store_id' => $byHand])->save();
        $this->approve($place, $token, ['tin' => '306000003'])->assertStatus(409)->assertJsonPath('code', 'duplicate')->assertJsonPath('data.store.id', $byHand);
    }

    /** Whose permission it takes, and a second step. */
    public function test_who_may_approve(): void
    {
        $place = $this->sentPlace($this->makeAgent());
        $this->approve($place, $this->confirmedSession($this->makeMember(PlatformRole::VIEWER)))->assertForbidden();
        $this->approve($place, $this->signIn($this->makeMember(PlatformRole::SALES)))->assertForbidden()->assertJsonPath('code', 'reauth_required');
        $this->assertSame(0, Store::query()->count());
    }

    public function test_the_agent_gets_it_back_with_the_reason_and_with_the_days(): void
    {
        $this->freezeSecond();
        $agent = $this->makeAgent();
        $place = $this->sentPlace($agent, ['submitted_at' => now()->subHours(5), 'reserved_until' => now()->addDay()]);
        $until = $place->reserved_until->copy();
        $token = $this->signIn($this->makeMember(PlatformRole::SALES));
        $place->forceFill(['submitted_at' => now()->subHours(5)])->save();
        $this->adminJson('POST', "/agent-places/{$place->uuid}/return", $token, [])->assertJsonValidationErrors('reason');
        AgentContract::assertAnswers('admin.agent_place_returned', $this->adminJson('POST', "/agent-places/{$place->uuid}/return", $token, ['reason' => "Osh narxi noto'g'ri."]));

        $place->refresh();
        $this->assertSame([AgentPlaceStep::RETURNED, "Osh narxi noto'g'ri.", StoreApplicationStage::APPLICATION], [$place->step(), $place->return_reason, $place->application->stage]);
        $this->assertEquals($until->addHours(5), $place->reserved_until);
        $this->assertSame(['returned'], $place->events->map(fn ($event) => $event->kind->value)->all());
        $this->adminJson('POST', "/agent-places/{$place->uuid}/return", $token, ['reason' => 'Yana bir marta'])->assertStatus(409)->assertJsonPath('code', 'not_in_review');

        // Put right and sent again
        app(ApplicationPipeline::class)->move($place->application, StoreApplicationStage::REVIEW, $agent->user);
        $place->update(['submitted_at' => now(), 'returned_at' => null, 'return_reason' => null, 'reserved_until' => null]);
        $this->assertSame(AgentPlaceStep::IN_REVIEW, $place->refresh()->step());
        // A reservation without an end stays without one
        $this->adminJson('POST', "/agent-places/{$place->uuid}/return", $token, ['reason' => 'Yana bir marta'])->assertOk();
        $this->assertNull($place->refresh()->reserved_until);
    }

    public function test_the_pictures_are_the_offices_alone_to_see(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('agents/x.jpg', 'rasm');
        $place = $this->sentPlace($this->makeAgent());
        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $answer = $this->adminJson('GET', "/agent-places/{$place->uuid}/photo/outside", $token)->assertOk();
        $this->assertSame(['rasm', 'image/jpeg'], [$answer->getContent(), $answer->headers->get('Content-Type')]);
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $answer->headers->get('Cache-Control'));
        $this->adminJson('GET', "/agent-places/{$place->uuid}/photo/stand", $token)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->adminJson('GET', "/agent-places/{$place->uuid}/photo/outside")->assertUnauthorized();
    }

    /** The agent hears of both in their own bot, once it is so: a refusal tells them nothing. */
    public function test_the_agent_is_told(): void
    {
        config(['services.agent_telegram.bot_token' => 'agentlar-boti']);
        $agent = $this->makeAgent();
        $token = $this->confirmedSession($this->makeMember());
        $place = $this->sentPlace($agent);
        $told = fn () => Queue::pushed(SendTelegramRequest::class, fn (SendTelegramRequest $job) => $job->bot === TelegramBotApi::AGENTS)->map(fn (SendTelegramRequest $job) => [(int) $job->params['chat_id'], $job->params['text']])->all();

        $this->approve($place, $token, ['called' => false])->assertStatus(422);
        $this->approve($place, $token, ['version' => $place->version + 1])->assertStatus(409);
        $this->assertSame([], $told());

        $this->approve($place, $token)->assertOk();
        $returned = $this->sentPlace($agent);
        $this->adminJson('POST', "/agent-places/{$returned->uuid}/return", $token, ['reason' => "Osh narxi noto'g'ri."])->assertOk();
        $messages = $told();
        $this->assertSame([$agent->telegram_id, $agent->telegram_id], array_column($messages, 0));
        $this->assertStringContainsString("«{$place->name}» tekshiruvdan o'tdi", $messages[0][1]);
        $this->assertStringContainsString("Osh narxi noto'g'ri.", $messages[1][1]);
        $this->assertStringNotContainsString($place->owner_phone, json_encode($messages) ?: '');
    }
}
