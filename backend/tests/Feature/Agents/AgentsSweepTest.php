<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use App\Services\Admin\Stores\ApplicationPipeline;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** agents:sweep: reservations end, and nobody's phone is kept longer than it is needed (plan 6, no. 21). */
class AgentsSweepTest extends TestCase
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
        Storage::fake(AgentPlace::PHOTO_DISK);
        config(['agents.retention' => ['unagreed_days' => 4, 'released_days' => 11]]);
    }

    private function agreed(array $with = [], StoreApplicationStage $stage = StoreApplicationStage::APPLICATION, string $source = 'agent'): AgentPlace
    {
        static $n = 0;

        return $this->makePlace($this->agent, ['application_id' => $this->makeApplication($stage, $source)->id, 'owner_phone' => '+99893222' . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'consent_at' => now(), ...$with]);
    }

    public function test_a_reservation_that_is_over_lets_the_place_go(): void
    {
        $over = ['reserved_until' => now()->subSecond()];
        $gone = [$this->agreed($over), $this->agreed(['returned_at' => now(), 'submitted_at' => now()] + $over), $site = $this->agreed($over, source: 'website')];
        $kept = [
            $this->agreed(['reserved_until' => now()->addSecond()]), $this->agreed(), $this->agreed(['submitted_at' => now()] + $over, StoreApplicationStage::REVIEW),
            $this->agreed(['submitted_at' => now()] + $over, StoreApplicationStage::TRAINING), $this->makePlace($this->agent),
        ];
        $this->artisan('agents:sweep')->expectsOutput('expired: 3')->assertSuccessful();
        foreach ($gone as $place) {
            $this->assertSame('expired', $place->refresh()->release_reason?->value);
            $this->assertSame([['reason' => 'expired']], $place->events()->pluck('data')->all());
        }
        foreach ($kept as $place) {
            $this->assertNull($place->refresh()->released_at);
        }
        $this->assertSame(StoreApplicationStage::REJECTED, $gone[0]->application->refresh()->stage);
        // The site's own stays open for the office
        $this->assertSame(StoreApplicationStage::APPLICATION, $site->application->refresh()->stage);
        $this->artisan('agents:sweep')->doesntExpectOutput('expired: 3')->assertSuccessful();
    }

    /** While the agents are switched off the office's refusal does not touch the place. */
    public function test_a_place_whose_application_was_refused_meanwhile_is_let_go(): void
    {
        config(['services.agent_telegram.bot_token' => 'agentlar-boti']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
        $kept = $this->agreed();
        $place = $this->agreed(['submitted_at' => now()], StoreApplicationStage::REVIEW);
        config(['agents.enabled' => false]);
        app(ApplicationPipeline::class)->reject($place->application, $this->office, 'Sinov');
        $this->artisan('agents:sweep')->assertSuccessful();
        $this->assertNull($place->refresh()->released_at);

        config(['agents.enabled' => true]);
        $this->artisan('agents:sweep')->expectsOutput('rejected: 1')->assertSuccessful();
        $this->assertSame([AgentPlaceRelease::REJECTED, null], [$place->refresh()->release_reason, $kept->refresh()->released_at]);
        $this->assertSame([['rejected', null]], $place->events()->get()->map(fn ($event) => [$event->kind->value, $event->user_id])->all());
        Http::assertSentCount(1);
        // The phone is free for another agent
        $this->makePlace($this->makeAgent(), ['owner_phone' => $place->owner_phone, 'consent_at' => now(), 'application_id' => $this->makeApplication()->id]);
        $this->artisan('agents:sweep')->doesntExpectOutput('rejected: 1')->assertSuccessful();
    }

    public function test_one_that_ends_tomorrow_is_told_of_once(): void
    {
        config(['services.agent_telegram.bot_token' => 'agentlar-boti']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
        $this->travelTo(now('Asia/Tashkent')->setTime(9, 17));
        $end = fn (int $days) => ['reserved_until' => now('Asia/Tashkent')->addDays($days)->endOfDay()->utc()];
        $this->agreed(['name' => 'Ertaga tugaydi'] + $end(1));
        $this->agreed($end(0));
        $this->agreed($end(2));
        $this->agreed(['submitted_at' => now()] + $end(1), StoreApplicationStage::REVIEW);
        $this->artisan('agents:sweep --daily')->expectsOutput('reminded: 1')->assertSuccessful();
        $this->artisan('agents:sweep --daily')->doesntExpectOutput('reminded: 1')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/botagentlar-boti/') && (string) $request['chat_id'] === (string) $this->agent->telegram_id && str_contains($request['text'], '«Ertaga tugaydi»'));
    }

    public function test_personal_data_goes_after_its_time(): void
    {
        $disk = Storage::disk(AgentPlace::PHOTO_DISK);
        $whole = function (array $with = []) use ($disk): AgentPlace {
            static $n = 0;
            $n++;
            $disk->put("agent-places/{$n}/outside.jpg", 'x');

            return $this->agreed([
                'consent_at' => null, 'owner_name' => 'Karim aka', 'lat' => 41.2, 'lng' => 69.2, 'seen_lat' => 41.2, 'seen_lng' => 69.2, 'seen_accuracy_m' => 9, 'seen_at' => now(), 'photo_path' => "agent-places/{$n}/outside.jpg", 'photo_at' => now(),
                'menu' => [['key' => 'a', 'name' => 'Osh', 'price' => null, 'category_id' => null]],
                'work' => ['delivery' => true, 'pickup' => false, 'delivery_fee' => null, 'open' => null, 'close' => null, 'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => '+998935550022']], ...$with,
            ]);
        };
        $unagreed = $whole();
        $released = $whole(['released_at' => now(), 'release_reason' => 'given_up', 'consent_at' => now()]);
        $agreed = $whole(['consent_at' => now()]);
        $this->travel(3)->days();
        $changed = $whole();
        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->artisan('agents:sweep --daily')->expectsOutput('forgotten: 1')->assertSuccessful();
        $unagreed->refresh();
        $this->assertSame([null, null, null, null, null, null], [$unagreed->owner_phone, $unagreed->owner_name, $unagreed->seen_lat, $unagreed->seen_at, $unagreed->photo_path, $unagreed->photo_at]);
        $this->assertSame([2, 'Sinov oshxonasi', 41.2], [$unagreed->version, $unagreed->name, $unagreed->lat]);
        $this->assertEquals(['self' => false, 'name' => null, 'phone' => null], $unagreed->work['staff']);
        $this->assertCount(3, $disk->allFiles());
        foreach ([$released, $agreed, $changed] as $place) {
            $this->assertNotNull($place->refresh()->owner_phone);
        }

        $this->travel(7)->days();
        $changed->touch();
        $this->artisan('agents:sweep --daily')->expectsOutput('forgotten: 1')->assertSuccessful();
        $this->assertNull($released->refresh()->owner_phone);
        $this->assertNotNull($agreed->refresh()->owner_phone);
        $this->artisan('agents:sweep --daily')->doesntExpectOutput('forgotten: 1')->assertSuccessful();
    }

    /** Whom the agent is to call stays until the application is closed, however long that takes. */
    public function test_an_open_application_of_the_site_keeps_its_phone(): void
    {
        $lead = $this->agreed(['consent_at' => null, 'owner_name' => 'Karim aka'], source: 'website');
        $closed = $this->agreed(['consent_at' => null], StoreApplicationStage::ACTIVE, 'website');
        $this->travel(5)->days();
        $this->artisan('agents:sweep --daily')->expectsOutput('forgotten: 1')->assertSuccessful();
        $this->assertSame(['Karim aka', null], [$lead->refresh()->owner_name, $closed->refresh()->owner_phone]);
        $this->assertNotNull($lead->owner_phone);

        // Let go of, it is forgotten as any other
        $lead->update(['released_at' => now(), 'release_reason' => 'given_up']);
        $this->travel(12)->days();
        $this->artisan('agents:sweep --daily')->expectsOutput('forgotten: 1')->assertSuccessful();
        $this->assertNull($lead->refresh()->owner_phone);
    }

    /** What was written down does not stay for good because nobody uses it any more */
    public function test_personal_data_goes_in_its_time_switched_off_too(): void
    {
        $place = $this->agreed(['consent_at' => null, 'owner_name' => 'Karim aka']);
        $this->travel(60)->days();
        config(['agents.enabled' => false]);
        $this->artisan('agents:sweep')->assertSuccessful();
        $this->assertNotNull($place->refresh()->owner_phone);
        $this->artisan('agents:sweep --daily')->assertSuccessful();
        $this->assertSame([null, null], [$place->refresh()->owner_phone, $place->owner_name]);
    }

    public function test_it_is_on_the_schedule_and_does_nothing_switched_off(): void
    {
        $commands = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'agents:sweep'))->map(fn ($event) => $event->expression)->values()->all();
        $this->assertSame(['* * * * *', '17 9 * * *'], $commands);
        $place = $this->agreed(['reserved_until' => now()->subDay()]);
        config(['agents.enabled' => false]);
        $this->artisan('agents:sweep')->assertSuccessful();
        $this->artisan('agents:sweep --daily')->assertSuccessful();
        $this->assertNull($place->refresh()->released_at);
    }
}
