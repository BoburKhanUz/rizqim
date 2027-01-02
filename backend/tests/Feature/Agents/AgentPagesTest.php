<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use App\Models\Category;
use App\Models\District;
use App\Models\Region;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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
        $called = ['checklist' => ['contacted' => ['done_at' => now()->toIso8601String()]]];
        $later = $this->makePlace($agent, ['name' => 'Kelishilgan, keyin', 'application_id' => $at(StoreApplicationStage::APPLICATION), 'consent_at' => now(), 'reserved_until' => now()->addDays(9)]);
        $this->makePlace($agent, ['name' => 'Boshlangan']);
        $this->makePlace($agent, ['name' => 'Kelishilgan, oldin', 'application_id' => $at(StoreApplicationStage::APPLICATION), 'consent_at' => now(), 'reserved_until' => now()->addDays(2)]);
        $this->makePlace($agent, ['name' => 'Saytdan, ertaga', 'application_id' => $at(StoreApplicationStage::APPLICATION, 'website', ['due_on' => now()->addDay()] + $called)]);
        $this->makePlace($agent, ['name' => 'Saytdan, bugun', 'application_id' => $at(StoreApplicationStage::APPLICATION, 'website', ['due_on' => now()])]);
        $this->makePlace($agent, ['name' => 'Qaytarilgan', 'application_id' => $at(StoreApplicationStage::APPLICATION), 'consent_at' => now(), 'returned_at' => now(), 'return_reason' => 'Rasm xira']);
        $this->makePlace($agent, ['name' => 'Tasdiqlangan', 'application_id' => $at(StoreApplicationStage::TRAINING), 'consent_at' => now(), 'submitted_at' => now()]);
        $checked = $this->makePlace($agent, ['name' => 'Tekshiruvda', 'application_id' => $at(StoreApplicationStage::REVIEW), 'consent_at' => now(), 'submitted_at' => now()]);
        $open = $this->makePlace($agent, ['name' => 'Ochiq', 'application_id' => $at(StoreApplicationStage::ACTIVE)]);
        $this->makePlace($agent, ['name' => 'Rad etilgan', 'application_id' => $at(StoreApplicationStage::REJECTED)]);
        $night = $this->makePlace($agent, ['name' => 'Tashlangan', 'released_at' => now(), 'release_reason' => 'given_up']);
        $other = $this->makePlace($this->makeAgent(), ['name' => 'Boshqaniki']);

        $other->record(AgentPlaceEventKind::CREATED, $agent->user);
        $checked->record(AgentPlaceEventKind::CONSENTED);
        $checked->record(AgentPlaceEventKind::SUBMITTED, $agent->user);
        $later->record(AgentPlaceEventKind::CREATED, $this->office);
        $later->record(AgentPlaceEventKind::RETURNED, $this->office);
        $open->record(AgentPlaceEventKind::OPENED, $agent->user)->forceFill(['created_at' => now()->setTimezone('Asia/Tashkent')->startOfDay()->subSecond()->utc()])->save();
        // Today here, yesterday still on the clock the database keeps
        $night->record(AgentPlaceEventKind::CREATED, $agent->user)->forceFill(['created_at' => now()->setTimezone('Asia/Tashkent')->startOfDay()->addHour()->utc()])->save();

        $today = $this->agentJson($agent, 'GET', 'today');
        AgentContract::assertAnswers('agents.today', $today);
        $this->assertSame(now('Asia/Tashkent')->format('Y-m-d'), $today->json('data.date'));
        $this->assertSame([
            ['Tasdiqlangan', 'approved'], ['Qaytarilgan', 'returned'], ['Saytdan, bugun', 'lead'], ['Saytdan, ertaga', 'lead'],
            ['Kelishilgan, oldin', 'draft'], ['Kelishilgan, keyin', 'draft'], ['Boshlangan', 'draft'],
        ], array_map(fn (array $row) => [$row['place']['name'], $row['why']], $today->json('data.go')));
        $this->assertSame(['Saytdan, ertaga'], array_values(array_map(fn (array $row) => $row['place']['name'], array_filter($today->json('data.go'), fn (array $row) => $row['place']['contacted']))));
        $this->assertSame([['Tashlangan', 'created'], ['Tekshiruvda', 'submitted']], array_map(fn (array $row) => [$row['name'], $row['kind']], $today->json('data.done_today')));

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

    /** Plan 6, no. 10. Whatever the route does, another agent's place is as one that does not exist. */
    public function test_no_route_opens_another_agents_place(): void
    {
        Storage::fake(AgentPlace::PHOTO_DISK);
        $foreign = $this->makePlace($this->makeAgent(), ['name' => 'Begona joy', 'owner_phone' => '+998935550077', 'photo_path' => 'agent-places/begona.jpg', 'photo_at' => now()]);
        Storage::disk(AgentPlace::PHOTO_DISK)->put('agent-places/begona.jpg', 'rasm');
        $row = fn () => AgentPlace::query()->toBase()->find($foreign->id);
        $before = $row();
        $agent = $this->makeAgent();
        $own = $this->makePlace($agent);
        $bodies = [
            'PUT ' => ['version' => 1, 'name' => 'Yangi nom'], 'POST /consent/send' => ['channel' => 'auto'], 'POST /consent' => ['code' => '123456'],
            'POST /give-up' => ['reason' => 'Ulgurmayman'], 'POST /checks' => ['staff_trained' => true],
        ];
        $walked = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/agents/places/{uuid}')) {
                continue;
            }
            $walked[] = $name = $route->methods()[0] . ' ' . substr($route->uri(), strlen('api/v1/agents/places/{uuid}'));
            $ask = function (string $uuid) use ($agent, $route, $name, $bodies) {
                $body = $name === 'POST /photo' ? ['kind' => 'outside', 'photo' => UploadedFile::fake()->image('joy.jpg', 40, 40)] : $bodies[$name] ?? [];
                // (Not agentJson(): a file goes in a form)
                $this->app['auth']->forgetGuards();
                $this->flushHeaders();

                return $this->call($route->methods()[0], strtr($route->uri(), ['{uuid}' => $uuid, '{kind}' => 'outside']), $body, files: array_filter($body, fn ($value) => $value instanceof UploadedFile),
                    server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $this->agentToken($agent), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
            };
            $answer = $ask($foreign->uuid);
            $this->assertSame([404, 'not_found'], [$answer->getStatusCode(), $answer->json('data.reason')], $name);
            $this->assertSame($ask((string) Str::uuid())->json(), $answer->json(), $name);
            // The same words about a place of one's own are understood: it was the place that was refused, not they
            $mine = $ask($own->uuid);
            $this->assertTrue($mine->isSuccessful() || !in_array($mine->json('data.reason'), [null, 'not_found'], true), "{$name}: {$mine->getStatusCode()} {$mine->getContent()}");
        }
        $this->assertEqualsCanonicalizing([
            'GET ', 'PUT ', 'POST /photo', 'GET /photo/{kind}', 'POST /submit', 'POST /give-up', 'POST /contacted', 'POST /pos-wanted', 'POST /consent/send', 'POST /consent', 'POST /checks', 'POST /test-order', 'POST /open',
        ], $walked);
        $this->assertEquals([$before, 0], [$row(), $foreign->events()->count()]);
    }
}
