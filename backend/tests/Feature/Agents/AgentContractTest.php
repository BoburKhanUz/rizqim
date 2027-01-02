<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Places\PlacePresenter;
use App\Enums\StoreApplicationStage;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** The shapes, the examples the clients are built against, the reasons and the presenter of a place: none can change alone. */
class AgentContractTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    public function test_every_example_has_its_shape_its_status_and_a_route(): void
    {
        $names = AgentContract::names();
        $this->assertGreaterThan(80, count($names));
        $seen = [];
        foreach ($names as $name) {
            $fixture = AgentContract::fixture($name);
            $this->assertSame(['name', 'request', 'status', 'response', 'note'], array_keys($fixture), $name);
            $this->assertSame(['method', 'path', 'query', 'headers', 'body'], array_keys($fixture['request']), $name);
            $this->assertSame($name, $fixture['name']);
            AgentContract::assertShape(AgentContract::envelope($name), $fixture['response'], $name);

            $request = \Illuminate\Http\Request::create($fixture['request']['path'], $fixture['request']['method']);
            $action = Route::getRoutes()->match($request)->getActionName();
            $this->assertStringContainsString('Agent', $action, $name);

            if ($fixture['status'] >= 400) {
                $reason = AgentContract::reason($fixture['response']['data']['reason']);
                $this->assertSame([$reason->status(), $reason->text()], [$fixture['status'], AgentContract::sentence($fixture['response']['message'])], $name);
                $this->assertStringEndsWith(".{$reason->status()}.{$reason->value}", $name);
                $seen[$reason->value] = true;
            } else {
                $this->assertContains($fixture['status'], [200, 201], $name);
                $seen[implode('.', array_slice(explode('.', $name), 0, 2))] = true;
            }
        }
        $this->assertSame([], array_diff([...array_column(AgentReason::cases(), 'value'), ...array_keys(AgentContract::SHAPES)], array_keys($seen)), 'a reason or a shape without an example');
    }

    /** The checker itself: it does see a difference */
    public function test_a_difference_is_found(): void
    {
        $row = AgentContract::fixture('agents.places')['response']['data']['places'][0];
        AgentContract::assertShape(AgentShapes::PLACE_ROW, $row);
        foreach ([['step' => 'nowhere'], ['name' => null], ['lat' => '41.2'], ['agent' => 1], ['district' => ['id' => 1]], ['district' => []]] as $change) {
            try {
                AgentContract::assertShape(AgentShapes::PLACE_ROW, array_replace($row, $change));
            } catch (\PHPUnit\Framework\AssertionFailedError) {
                continue;
            }
            $this->fail('not seen: ' . json_encode($change));
        }
        $this->addToAssertionCount(1);
    }

    /** What the presenter makes of a real place, at each step. */
    public function test_the_presenter_answers_the_shape_at_every_step(): void
    {
        $this->setUpAgents();
        $agent = $this->makeAgent();
        $full = [
            'lat' => 41.2756, 'lng' => 69.2034, 'address' => "Sinov ko'chasi, 1", 'district_id' => $this->district->id, 'owner_name' => 'Karim aka', 'photo_path' => 'x.jpg', 'photo_at' => now(),
            'menu' => [['key' => 'a', 'name' => 'Osh', 'price' => '35000.00', 'category_id' => 1]],
            'work' => ['delivery' => false, 'pickup' => true, 'delivery_fee' => null, 'open' => '09:00', 'close' => '21:00', 'staff' => ['self' => true, 'name' => null, 'phone' => null]],
        ];
        $agreed = $full + ['consent_at' => now()->subDay(), 'reserved_until' => now()->addDay()];
        $of = fn (StoreApplicationStage $stage, string $source = 'agent') => $this->makeApplication($stage, $source)->id;
        $n = 0;
        $phone = function () use (&$n) {
            return ['owner_phone' => '+99893555' . (1000 + $n++)];
        };
        $places = [
            [AgentPlaceStep::DRAFT, []],
            [AgentPlaceStep::LEAD, $phone() + ['application_id' => $of(StoreApplicationStage::APPLICATION, 'website')]],
            [AgentPlaceStep::AGREED, $agreed + $phone() + ['application_id' => $of(StoreApplicationStage::APPLICATION)]],
            [AgentPlaceStep::IN_REVIEW, $agreed + $phone() + ['submitted_at' => now(), 'application_id' => $of(StoreApplicationStage::REVIEW)]],
            [AgentPlaceStep::RETURNED, $agreed + $phone() + ['submitted_at' => now(), 'returned_at' => now(), 'return_reason' => 'Sinov', 'application_id' => $of(StoreApplicationStage::APPLICATION)]],
            [AgentPlaceStep::APPROVED, $agreed + $phone() + ['submitted_at' => now(), 'staff_trained_at' => now(), 'application_id' => $of(StoreApplicationStage::TRAINING)]],
            [AgentPlaceStep::OPEN, $agreed + $phone() + ['submitted_at' => now(), 'application_id' => $of(StoreApplicationStage::ACTIVE)]],
            [AgentPlaceStep::RELEASED, $agreed + $phone() + ['released_at' => now(), 'release_reason' => AgentPlaceRelease::GIVEN_UP]],
        ];
        foreach ($places as [$step, $with]) {
            $place = $this->makePlace($agent, $with);
            $place->record(AgentPlaceEventKind::CREATED, $agent->user);
            $answer = PlacePresenter::place($place->refresh());
            AgentContract::assertShape(AgentShapes::PLACE, $answer, $step->value);
            $this->assertSame([$step->value, $step->editable()], [$answer['step'], $answer['editable']]);
            $this->assertSame($step === AgentPlaceStep::APPROVED, $answer['checks'] !== null, $step->value);
            $this->assertSame(in_array($step, [AgentPlaceStep::DRAFT, AgentPlaceStep::OPEN, AgentPlaceStep::RELEASED], true), $answer['owner_phone'] === null, $step->value);
            $this->assertSame($step === AgentPlaceStep::LEAD, $answer['from_site']);
        }
        $this->assertSame(['consent', 'dishes', 'hours', 'way', 'staff'], array_values(array_diff(array_column(PlacePresenter::missing($this->makePlace($agent)), 'key'), ['point', 'address', 'district', 'photo'])));
        $ready = AgentPlace::query()->inStep(AgentPlaceStep::AGREED)->sole();
        $this->assertSame([], PlacePresenter::missing($ready));
        // The number the office typed counts, and a dish half written does too
        Setting::query()->create(['key' => 'agents_min_dishes', 'value' => '2', 'group' => 'agents']);
        Cache::flush();
        $ready->menu = [['key' => 'a', 'name' => 'Osh', 'price' => null, 'category_id' => null]];
        $ready->work = ['delivery' => true, 'pickup' => true, 'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => null]] + $ready->work;
        $this->assertSame(['dishes', 'dish_price', 'dish_category', 'delivery', 'staff'], array_column(PlacePresenter::missing($ready), 'key'));
    }
}
