<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Setting;
use App\Models\StoreApplication;
use App\Models\StoreTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** Sent to the office, given up, an owner who was called, a till that is wanted. */
class PlaceStepsTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpAgents();
        $this->agent = $this->makeAgent();
    }

    /** Everything the office needs, the consent included */
    private function ready(array $with = [], string $source = StoreApplication::SOURCE_AGENT): AgentPlace
    {
        $category = Category::query()->firstOrCreate(['slug' => 'issiq-taomlar'], ['name' => 'Issiq taomlar']);

        return $this->makePlace($this->agent, [
            'application_id' => $this->makeApplication(source: $source)->id, 'name' => 'Baraka', 'kind' => 'cafe', 'lat' => 41.2, 'lng' => 69.2, 'address' => "Bog' ko'chasi, 1", 'district_id' => $this->district->id,
            'owner_name' => 'Salim aka', 'owner_phone' => '+998935550077', 'photo_path' => 'x.jpg', 'photo_at' => now(), 'consent_at' => now(), 'tin' => '301234567',
            'menu' => [['key' => 'a', 'name' => 'Osh', 'price' => '30000.00', 'category_id' => $category->id]],
            'work' => ['delivery' => true, 'pickup' => false, 'delivery_fee' => '0.00', 'open' => '09:00', 'close' => '21:00', 'staff' => ['self' => true, 'name' => null, 'phone' => null]], ...$with,
        ]);
    }

    private function act(AgentPlace $place, string $what, array $data = [], ?string $key = null): \Illuminate\Testing\TestResponse
    {
        return $this->agentJson($this->agent, 'POST', "places/{$place->uuid}/{$what}", $data, $key !== null ? ['Idempotency-Key' => $key] : []);
    }

    public function test_a_whole_place_goes_to_the_office_with_its_application(): void
    {
        $place = $this->ready();
        $key = (string) Str::uuid();
        $answer = $this->act($place, 'submit', key: $key);
        AgentContract::assertAnswers('agents.submit', $answer);
        $answer->assertJsonPath('data.step', 'in_review')->assertJsonPath('data.editable', false);
        $application = StoreApplication::query()->sole();
        $this->assertSame([StoreApplicationStage::REVIEW, 'Baraka', 'cafe', 'Salim aka', '+998935550077', '301234567', $this->region->id],
            [$application->stage, $application->name, $application->format->value, $application->owner_name, $application->phone, $application->tin, $application->region_id]);
        // The lost answer comes again; a second sending is none
        $this->assertSame($answer->json(), $this->act($place, 'submit', key: $key)->json());
        $this->act($place, 'submit')->assertStatus(409)->assertJsonPath('data.reason', 'not_editable');
        $this->assertSame(['submitted'], $place->events()->pluck('kind')->map->value->all());
    }

    public function test_what_is_missing_is_named(): void
    {
        Setting::query()->create(['key' => 'agents_min_dishes', 'value' => '2']);
        $place = $this->ready(['work' => ['delivery' => false, 'pickup' => false, 'delivery_fee' => null, 'open' => '09:00', 'close' => null, 'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => '+998 93']]]);
        $answer = $this->act($place, 'submit');
        AgentContract::assertAnswers('agents.submit.422.incomplete', $answer);
        $this->assertSame(['dishes', 'hours', 'way', 'staff'], array_column($answer->json('data.missing'), 'key'));
        // The app's page names the same before anything is sent
        $this->assertSame($answer->json('data.missing'), $this->agentJson($this->agent, 'GET', "places/{$place->uuid}")->json('data.missing'));
        $this->assertSame(StoreApplicationStage::APPLICATION, $place->application->refresh()->stage);

        $this->assertContains('consent', array_column($this->act($this->makePlace($this->agent), 'submit')->assertStatus(422)->json('data.missing'), 'key'));
    }

    /** An empty fee would open a restaurant that delivers for nothing; a 0 that was typed is free delivery (test above). */
    public function test_a_place_that_delivers_says_for_how_much(): void
    {
        $place = $this->ready();
        $place->update(['work' => ['delivery_fee' => null] + $place->work]);
        $answer = $this->act($place, 'submit')->assertStatus(422);
        $this->assertSame([['key' => 'delivery', 'label' => 'Yetkazish narxi']], $answer->json('data.missing'));
        // Nobody asks where nothing is delivered
        $place->update(['work' => ['delivery' => false, 'pickup' => true] + $place->work]);
        $this->act($place, 'submit')->assertOk();
    }

    /** An agent at a restaurant's till takes its test order and its customers' orders: nobody's, a former agent's neither */
    public function test_no_agent_is_a_restaurants_staff(): void
    {
        $former = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'x']);
        // And a second number, known by the Telegram behind it
        User::factory()->create(['phone' => '+998935550070', 'telegram_id' => (string) $this->agent->telegram_id]);
        foreach ([$this->agent, $former, (object) ['id' => 900, 'phone' => '+998935550070']] as $one) {
            $with = fn (string $phone) => ['work' => ['delivery' => true, 'pickup' => false, 'delivery_fee' => '0.00', 'open' => '09:00', 'close' => '21:00', 'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => $phone]]];
            $place = $this->ready($with((string) preg_replace('/^(\+998)(\d\d)/', '$1 $2 ', $one->phone)) + ['owner_phone' => '+99893555' . (1000 + $one->id)]);
            $answer = $this->act($place, 'submit');
            AgentContract::assertAnswers('agents.submit.422.incomplete', $answer);
            $this->assertSame([['key' => 'staff_phone', 'label' => 'Xodimning raqami RIZQIM agentiniki']], $answer->json('data.missing'));
            // The draft does not say whose number it is, or a list of numbers could be tried on it; nor does a place that is not ready
            $this->assertSame([], $this->agentJson($this->agent, 'GET', "places/{$place->uuid}")->assertOk()->json('data.missing'));
            $this->assertSame([], $this->agentJson($this->agent, 'PUT', "places/{$place->uuid}", ['version' => $place->refresh()->version, 'work' => $place->work])->assertOk()->json('data.missing'));
            $place->update(['address' => null]);
            $this->assertSame(['address'], array_column($this->act($place, 'submit')->assertStatus(422)->json('data.missing'), 'key'));
            $place->update(['address' => "Navoiy ko'chasi 1"] + $with('+998937000001'));
            $this->act($place, 'submit')->assertOk();
        }
    }

    public function test_the_sendings_of_an_agent_are_counted(): void
    {
        config(['agents.limits.submits_per_day' => 2]);
        $place = $this->ready(['address' => null]);
        $this->act($place, 'submit')->assertStatus(422);
        $this->act($this->ready(['address' => null, 'owner_phone' => '+998935551999']), 'submit')->assertStatus(422);
        $this->act($place, 'submit')->assertStatus(429);
        $theirs = $this->makePlace($other = $this->makeAgent());
        $this->agentJson($other, 'POST', "places/{$theirs->uuid}/submit")->assertStatus(422);
    }

    public function test_a_returned_place_is_sent_again(): void
    {
        $place = $this->ready(['submitted_at' => now()->subDay(), 'returned_at' => now(), 'return_reason' => "Narxni to'g'rilang"]);
        $this->assertSame(AgentPlaceStep::RETURNED, $place->step());
        $this->act($place, 'submit')->assertOk()->assertJsonPath('data.step', 'in_review')->assertJsonPath('data.returned_at', null)->assertJsonPath('data.return_reason', null);
        $this->assertTrue($place->refresh()->submitted_at->equalTo(now()));
    }

    public function test_a_reservation_that_is_over_sends_nothing(): void
    {
        AgentContract::assertAnswers('agents.submit.409.reservation_over', $this->act($this->ready(['reserved_until' => now()->subSecond()]), 'submit'));
    }

    public function test_giving_up_frees_the_phone_and_closes_the_agents_application(): void
    {
        $place = $this->ready(['reserved_until' => now()->addDay(), 'work' => ['delivery' => true, 'pickup' => false, 'delivery_fee' => null, 'open' => '09:00', 'close' => '21:00', 'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => '+998935550022']]]);
        $answer = $this->act($place, 'give-up', ['reason' => 'Fikridan qaytdi, +998935550077']);
        AgentContract::assertAnswers('agents.give_up', $answer);
        $answer->assertJsonPath('data.owner_phone', null)->assertJsonPath('data.reserved_until', null);
        $this->assertEquals(['self' => false, 'name' => null, 'phone' => null], $answer->json('data.work.staff'));
        $this->assertSame(AgentPlaceRelease::GIVEN_UP, $place->refresh()->release_reason);
        $application = StoreApplication::query()->sole();
        $this->assertSame(StoreApplicationStage::REJECTED, $application->stage);
        $this->assertStringContainsString('Fikridan qaytdi', $application->rejected_reason);
        $this->act($place, 'give-up', ['reason' => 'Yana bir marta'])->assertOk();
        $this->assertSame(1, $place->events()->count());
        $this->assertStringNotContainsString('5550077', AuditLog::query()->get()->toJson());
        // Another agent's consent of the same owner has room
        $this->makePlace($this->makeAgent(), ['owner_phone' => '+998935550077', 'consent_at' => now()]);
    }

    public function test_an_application_of_the_site_goes_back_to_the_office_as_it_was(): void
    {
        $place = $this->ready(source: 'website');
        $this->act($place, 'give-up', ['reason' => 'Ulgurmayman'])->assertOk()->assertJsonPath('data.step', 'released');
        $application = StoreApplication::query()->sole();
        $this->assertSame([StoreApplicationStage::APPLICATION, null], [$application->stage, $application->rejected_reason]);
    }

    public function test_what_the_office_has_is_not_given_up(): void
    {
        $place = $this->ready(['submitted_at' => now()]);
        $place->application->update(['stage' => StoreApplicationStage::REVIEW]);
        AgentContract::assertAnswers('agents.give_up.409.sent', $this->act($place, 'give-up', ['reason' => 'Ketdim']));
        $place->application->update(['stage' => StoreApplicationStage::TRAINING]);
        $this->act($place, 'give-up', ['reason' => 'Ketdim'])->assertJsonPath('data.reason', 'sent');
        $place->application->update(['stage' => StoreApplicationStage::ACTIVE]);
        $this->act($place, 'give-up', ['reason' => 'Ketdim'])->assertStatus(409)->assertJsonPath('data.reason', 'already_open');
        $this->assertNull($place->refresh()->released_at);
    }

    public function test_the_owner_of_a_site_application_is_called_once(): void
    {
        $lead = $this->makePlace($this->agent, ['application_id' => $this->makeApplication(source: 'website')->id]);
        $answer = $this->act($lead, 'contacted');
        AgentContract::assertAnswers('agents.contacted', $answer);
        $answer->assertJsonPath('data.contacted', true)->assertJsonPath('data.step', 'lead');
        $this->assertSame($answer->json('data'), $this->act($lead, 'contacted')->assertOk()->json('data'));
        $this->assertSame(1, $lead->events()->count());
        AgentContract::assertAnswers('agents.contacted.409.not_lead', $this->act($this->makePlace($this->agent), 'contacted'));
    }

    public function test_a_till_is_wanted_once_and_the_office_has_a_task(): void
    {
        $place = $this->ready();
        $answer = $this->act($place, 'pos-wanted');
        AgentContract::assertAnswers('agents.pos_wanted', $answer);
        $answer->assertJsonPath('data.pos_wanted', true);
        $this->act($place, 'pos-wanted')->assertOk();
        $task = StoreTask::query()->sole();
        $this->assertSame([$place->application_id, $this->office->id, $this->agent->user_id], [$task->application_id, $task->assignee_id, $task->created_by]);
        $this->assertStringContainsString('Sardor Agent', $task->title);
        $place->update(['released_at' => now(), 'release_reason' => 'office']);
        $this->act($this->makePlace($this->agent, ['released_at' => now(), 'release_reason' => 'office']), 'pos-wanted')->assertStatus(409);
    }

    /** Plan 6, no. 10 */
    public function test_every_step_of_another_agents_place_is_a_404(): void
    {
        $theirs = $this->makePlace($this->makeAgent());
        foreach (['submit' => [], 'give-up' => ['reason' => 'Meniki emas'], 'contacted' => [], 'pos-wanted' => []] as $what => $data) {
            AgentContract::assertAnswers('agents.404.not_found', $this->act($theirs, $what, $data));
        }
        $this->assertSame(0, $theirs->events()->count());
    }
}
