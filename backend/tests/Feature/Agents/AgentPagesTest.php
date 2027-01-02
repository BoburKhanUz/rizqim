<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Enums\StoreApplicationStage;
use App\Models\Category;
use App\Models\District;
use App\Models\Region;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** What an agent reads: themself, today, their places; and never another agent's. */
class AgentPagesTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->freezeSecond();
        // Noon in Tashkent: the day has a yesterday and a tomorrow on both clocks
        $this->travelTo(now()->setTimezone('Asia/Tashkent')->setTime(12, 0));
    }

    public function test_me_is_who_they_are_and_what_the_app_needs(): void
    {
        District::query()->create(['region_id' => $this->region->id, 'name_uz' => 'Boshqa tuman']);
        District::query()->create(['region_id' => Region::query()->create(['name_uz' => 'Begona viloyat'])->id, 'name_uz' => 'Begona tuman']);
        $parent = Category::query()->create(['name' => 'Ona', 'slug' => 'ona', 'is_active' => true]);
        Category::query()->create(['name' => 'Salat', 'slug' => 'salat', 'is_active' => true, 'parent_id' => $parent->id]);
        Category::query()->create(['name' => 'Yopiq', 'slug' => 'yopiq', 'is_active' => false]);
        config(['billing.commission.rizqim_courier' => '12.34', 'billing.commission.own_delivery' => '5.67', 'billing.commission.pickup' => 0]);

        $me = $this->agentJson($this->makeAgent(), 'GET', 'me');
        AgentContract::assertAnswers('agents.me', $me);
        $this->assertSame(['Agentlar tumani', 'Boshqa tuman'], array_column($me->json('data.districts'), 'name'));
        $this->assertSame(['Salat'], array_column($me->json('data.categories'), 'name'));
        $this->assertSame(['rizqim_courier' => '12.34', 'own_delivery' => '5.67', 'pickup' => '0.00'], $me->json('data.commission'));
        $this->assertSame(['min_dishes' => null, 'pay_text' => null, 'office_contact' => null], $me->json('data.texts'));

        $whole = $this->agentJson($this->makeAgent(['district_id' => null]), 'GET', 'me');
        AgentContract::assertAnswers('agents.me.unset', $whole);
        $this->assertSame([null, 'Agentlar viloyati'], [$whole->json('data.district'), $whole->json('data.area')]);
    }

    public function test_today_says_where_to_go_in_order_and_what_is_done(): void
    {
        $agent = $this->makeAgent();
        $at = fn (StoreApplicationStage $stage, string $source = 'agent', array $with = []) => tap($this->makeApplication($stage, $source))->update($with)->id;
        $later = $this->makePlace($agent, ['name' => 'Kelishilgan, keyin', 'application_id' => $at(StoreApplicationStage::APPLICATION), 'consent_at' => now(), 'reserved_until' => now()->addDays(9)]);
        $this->makePlace($agent, ['name' => 'Boshlangan']);
        $this->makePlace($agent, ['name' => 'Kelishilgan, oldin', 'application_id' => $at(StoreApplicationStage::APPLICATION), 'consent_at' => now(), 'reserved_until' => now()->addDays(2)]);
        $this->makePlace($agent, ['name' => 'Saytdan, ertaga', 'application_id' => $at(StoreApplicationStage::APPLICATION, 'website', ['due_on' => now()->addDay()])]);
        $this->makePlace($agent, ['name' => 'Saytdan, bugun', 'application_id' => $at(StoreApplicationStage::APPLICATION, 'website', ['due_on' => now()])]);
        $this->makePlace($agent, ['name' => 'Qaytarilgan', 'application_id' => $at(StoreApplicationStage::APPLICATION), 'consent_at' => now(), 'returned_at' => now(), 'return_reason' => 'Rasm xira']);
        $this->makePlace($agent, ['name' => 'Tasdiqlangan', 'application_id' => $at(StoreApplicationStage::TRAINING), 'consent_at' => now(), 'submitted_at' => now()]);
        $checked = $this->makePlace($agent, ['name' => 'Tekshiruvda', 'application_id' => $at(StoreApplicationStage::REVIEW), 'consent_at' => now(), 'submitted_at' => now()]);
        $open = $this->makePlace($agent, ['name' => 'Ochiq', 'application_id' => $at(StoreApplicationStage::ACTIVE)]);
        $this->makePlace($agent, ['name' => 'Rad etilgan', 'application_id' => $at(StoreApplicationStage::REJECTED)]);
        $this->makePlace($agent, ['name' => 'Tashlangan', 'released_at' => now(), 'release_reason' => 'given_up']);
        $other = $this->makePlace($this->makeAgent(), ['name' => 'Boshqaniki']);

        $other->record(AgentPlaceEventKind::CREATED, $agent->user);
        $checked->record(AgentPlaceEventKind::CONSENTED);
        $checked->record(AgentPlaceEventKind::SUBMITTED, $agent->user);
        $later->record(AgentPlaceEventKind::CREATED, $this->office);
        $later->record(AgentPlaceEventKind::RETURNED, $this->office);
        $open->record(AgentPlaceEventKind::OPENED, $agent->user)->forceFill(['created_at' => now()->setTimezone('Asia/Tashkent')->startOfDay()->subSecond()->utc()])->save();

        $today = $this->agentJson($agent, 'GET', 'today');
        AgentContract::assertAnswers('agents.today', $today);
        $this->assertSame(now('Asia/Tashkent')->format('Y-m-d'), $today->json('data.date'));
        $this->assertSame([
            ['Tasdiqlangan', 'approved'], ['Qaytarilgan', 'returned'], ['Saytdan, bugun', 'lead'], ['Saytdan, ertaga', 'lead'],
            ['Kelishilgan, oldin', 'draft'], ['Kelishilgan, keyin', 'draft'], ['Boshlangan', 'draft'],
        ], array_map(fn (array $row) => [$row['place']['name'], $row['why']], $today->json('data.go')));
        $this->assertSame([['Tekshiruvda', 'submitted']], array_map(fn (array $row) => [$row['name'], $row['kind']], $today->json('data.done_today')));

        AgentContract::assertAnswers('agents.today.done', $this->agentJson($this->makeAgent(), 'GET', 'today')->assertJsonPath('data.go', []));
    }

    public function test_places_are_their_own_by_step_and_name_page_by_page(): void
    {
        $agent = $this->makeAgent();
        $this->makePlace($this->makeAgent(), ['name' => 'Boshqaniki']);
        AgentContract::assertAnswers('agents.places.empty', $this->agentJson($agent, 'GET', 'places')->assertJsonPath('data.total', 0));

        foreach (range(1, 50) as $n) {
            $this->makePlace($agent, ['name' => "Joy {$n}"]);
        }
        $this->makePlace($agent, ['name' => "Lag'mon uyi", 'released_at' => now(), 'release_reason' => 'given_up']);

        $first = $this->agentJson($agent, 'GET', 'places');
        AgentContract::assertAnswers('agents.places', $first);
        $this->assertSame([50, 51, true, "Lag'mon uyi"], [count($first->json('data.places')), $first->json('data.total'), $first->json('data.has_more'), $first->json('data.places.0.name')]);
        $this->assertSame(['draft' => 50, 'lead' => 0, 'agreed' => 0, 'in_review' => 0, 'returned' => 0, 'approved' => 0, 'open' => 0, 'released' => 1], $first->json('data.counts'));
        $second = $this->agentJson($agent, 'GET', 'places?page=2')->assertOk();
        $this->assertSame([1, 2, false], [count($second->json('data.places')), $second->json('data.page'), $second->json('data.has_more')]);

        $this->assertSame(['released'], array_column($this->agentJson($agent, 'GET', 'places?step=released')->assertJsonPath('data.total', 1)->json('data.places'), 'step'));
        $this->assertSame(["Lag'mon uyi"], array_column($this->agentJson($agent, 'GET', 'places?q=' . urlencode('ЛАҒМОН'))->json('data.places'), 'name'));
        $this->agentJson($agent, 'GET', 'places?q=' . urlencode('%_'))->assertOk()->assertJsonPath('data.total', 0);
        $this->agentJson($agent, 'GET', 'places?q=Boshqaniki')->assertOk()->assertJsonPath('data.total', 0);
        $this->agentJson($agent, 'GET', 'places?step=yoq')->assertStatus(422);
    }

    public function test_one_place_whole_and_the_number_to_call(): void
    {
        $agent = $this->makeAgent();
        $draft = $this->makePlace($agent, ['owner_phone' => '+998935550077', 'owner_name' => 'Karim aka']);
        AgentContract::assertAnswers('agents.place.draft', $this->agentJson($agent, 'GET', "places/{$draft->uuid}")->assertJsonPath('data.call_phone', '+998935550077'));

        $store = Store::create(['name' => 'Ochiq qahvaxona', 'slug' => 'ochiq-qahvaxona', 'commission_rate' => 10, 'status' => 'active', 'phone' => '+998712000033']);
        $application = tap($this->makeApplication(StoreApplicationStage::ACTIVE))->update(['store_id' => $store->id]);
        $open = $this->makePlace($agent, ['owner_phone' => '+998935550077', 'owner_name' => 'Karim aka', 'application_id' => $application->id]);
        $answer = $this->agentJson($agent, 'GET', 'places/' . strtoupper($open->uuid));
        AgentContract::assertAnswers('agents.place.open', $answer);
        $this->assertSame([null, null, '+998712000033'], [$answer->json('data.owner_name'), $answer->json('data.owner_phone'), $answer->json('data.call_phone')]);
    }

    /** Whatever the route does, another agent's place is as one that does not exist. */
    public function test_no_route_opens_another_agents_place(): void
    {
        $foreign = $this->makePlace($this->makeAgent(), ['name' => 'Begona joy']);
        $agent = $this->makeAgent();
        $walked = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            // (Those of the draft, the consent and the opening: each of their own tests, once they are written)
            if (!str_starts_with($route->uri(), 'api/v1/agents/places/{uuid}') || str_contains(file_get_contents((new \ReflectionClass($route->getControllerClass()))->getFileName()), 'AgentStub::answer(')) {
                continue;
            }
            $walked++;
            $answers = array_map(function (string $uuid) use ($agent, $route) {
                $path = substr(strtr($route->uri(), ['{uuid}' => $uuid, '{kind}' => 'outside']), strlen('api/v1/agents/'));
                $answer = $this->agentJson($agent, $route->methods()[0], $path, [
                    'name' => 'X joy', 'version' => 1, 'code' => '123456', 'channel' => 'auto', 'reason' => 'sinov', 'staff_trained' => true, 'kind' => 'outside',
                ], ['Idempotency-Key' => (string) Str::uuid()]);

                return [$answer->getStatusCode(), $answer->json('data.reason'), $answer->json('message')];
            }, [$foreign->uuid, (string) Str::uuid()]);
            // (A draft is begun by putting a uuid of one's own; the foreign one is refused all the same)
            $this->assertContains($answers[0][0], [404, 422], $route->uri());
            if ($route->methods()[0] !== 'PUT') {
                $this->assertSame($answers[1], $answers[0], $route->uri());
            }
        }
        $this->assertSame(1, $foreign->refresh()->version);
        $this->assertGreaterThan(0, $walked);
    }
}
