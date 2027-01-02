<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Enums\StoreApplicationStage;
use App\Models\Store;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Stores\StoreAdminException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The pipeline of applications, where an agent's restaurant goes through it as any other, with its own lists. */
class AgentPipelineTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    /** What holds an application of the site today: never to be changed by the agents */
    private const SITE = [
        'application' => ['contacted'],
        'review' => ['tin_checked', 'legal_name', 'bank_account'],
        'menu' => ['menu_entered', 'prices', 'working_hours'],
        'devices' => [],
        'training' => ['staff_trained', 'owner_panel'],
        'trial' => ['owner_confirmed'],
    ];

    /** @return array<string, list<string>> */
    private function required(array $checklist): array
    {
        return array_map(fn (array $items) => array_values(array_column(array_filter($items, fn (array $item) => $item['required']), 'key')), array_column($checklist, 'items', 'stage'));
    }

    public function test_an_application_of_the_site_keeps_its_lists_and_an_agents_place_has_its_own(): void
    {
        $this->setUpAgents();
        $pipeline = app(ApplicationPipeline::class);
        $site = $this->makeApplication(source: 'website');
        $theirs = $this->makeApplication();
        $ofAgent = [...self::SITE, 'review' => ['tin_checked', 'legal_name'], 'training' => ['staff_trained']];

        $this->assertSame(self::SITE, $this->required($pipeline->checklist($site)));
        $this->assertSame($ofAgent, $this->required($pipeline->checklist($theirs)));
        // The same items are shown all the same
        $this->assertSame(array_map(fn ($stage) => array_column($stage['items'], 'key'), $pipeline->checklist($site)), array_map(fn ($stage) => array_column($stage['items'], 'key'), $pipeline->checklist($theirs)));

        // Given to an agent: theirs only once the owner has agreed
        $place = $this->makePlace($this->makeAgent(), ['application_id' => $site->id]);
        $this->assertSame(self::SITE, $this->required($pipeline->checklist($site)));
        $place->update(['consent_at' => now()]);
        $this->assertSame($ofAgent, $this->required($pipeline->checklist($site)));
        $place->update(['released_at' => now(), 'release_reason' => AgentPlaceRelease::OFFICE]);
        $this->assertSame(self::SITE, $this->required($pipeline->checklist($site)));

        // A till ticked as paired asks for a tariff and a first order of the site's alone
        foreach ([[$site, true], [$theirs, false]] as [$application, $asked]) {
            $application = $pipeline->tick($application, 'pos_paired', true, $this->office);
            $required = $this->required($pipeline->checklist($application));
            $this->assertSame([$asked, $asked], [in_array('tariff', $required['devices'], true), in_array('first_order', $required['trial'], true)]);
        }

        // Switched off: everybody's list is the site's, and no table of the agents is read
        config(['agents.enabled' => false]);
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            $asked[] = $query->sql;
        });
        $this->assertSame(self::SITE['review'], $this->required($pipeline->checklist($theirs))['review']);
        $pipeline->reject($theirs, $this->office, 'Sinov');
        $this->assertSame([], array_values(array_filter($asked, fn (string $sql) => str_contains($sql, 'agent'))));
    }

    public function test_the_bank_account_holds_the_sites_alone(): void
    {
        $this->setUpAgents();
        $pipeline = app(ApplicationPipeline::class);
        foreach (['website' => ['bank_account'], 'agent' => null] as $source => $missing) {
            $application = $this->makeApplication(StoreApplicationStage::REVIEW, $source);
            foreach (['tin_checked', 'legal_name'] as $item) {
                $application = $pipeline->tick($application, $item, true, $this->office);
            }
            $application->forceFill(['store_id' => Store::create(['name' => 'Yashirin', 'status' => 'pending', 'is_active' => false])->id])->save();
            try {
                $pipeline->move($application, StoreApplicationStage::MENU, $this->office);
                $this->assertNull($missing, $source);
            } catch (StoreAdminException $e) {
                $this->assertSame($missing, $e->data['missing'], $source);
            }
        }
    }

    public function test_a_refused_application_releases_its_place(): void
    {
        $this->setUpAgents();
        $agent = $this->makeAgent();
        $phone = ['owner_phone' => '+998935550011', 'consent_at' => now(), 'submitted_at' => now()];
        $place = $this->makePlace($agent, $phone + ['application_id' => $this->makeApplication(StoreApplicationStage::REVIEW)->id]);
        $gone = $this->makePlace($agent, ['released_at' => now()->subDay(), 'release_reason' => AgentPlaceRelease::GIVEN_UP, 'application_id' => $this->makeApplication()->id]);
        $pipeline = app(ApplicationPipeline::class);

        config(['services.agent_telegram.bot_token' => 'agentlar-boti']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
        $pipeline->reject($place->application, $this->office, "Bunday joy yo'q");
        // The agent is told that it is over, and not what the office wrote for itself
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => (string) $request['chat_id'] === (string) $agent->telegram_id && str_contains($request['text'], "«{$place->name}»") && !str_contains($request['text'], 'Bunday joy'));
        $place->refresh();
        $this->assertSame([AgentPlaceStep::RELEASED, AgentPlaceRelease::REJECTED], [$place->step(), $place->release_reason]);
        $event = $place->events()->sole();
        $this->assertSame(['rejected', $this->office->id, null], [$event->kind->value, $event->user_id, $event->data]);
        // The phone is free at once
        $this->makePlace($this->makeAgent(), $phone + ['application_id' => $this->makeApplication()->id]);

        // One released before keeps its own reason
        $pipeline->reject($gone->application, $this->office, 'Sinov');
        $this->assertSame([AgentPlaceRelease::GIVEN_UP, 0], [$gone->refresh()->release_reason, $gone->events()->count()]);
        Http::assertSentCount(1);
    }

    /** Moved back by hand it would be the agent's again with its days long over, and the next sweep would refuse the application. */
    public function test_an_application_with_an_agents_place_is_not_moved_back_by_hand(): void
    {
        $this->setUpAgents();
        $pipeline = app(ApplicationPipeline::class);
        $with = function (StoreApplicationStage $stage) {
            $application = $this->makeApplication($stage, 'website');
            $application->forceFill(['store_id' => $stage->needsStore() ? Store::create(['name' => 'Yashirin', 'status' => 'pending', 'is_active' => false])->id : null])->save();

            return $application;
        };
        $back = [[StoreApplicationStage::REVIEW, StoreApplicationStage::APPLICATION], [StoreApplicationStage::TRAINING, StoreApplicationStage::APPLICATION], [StoreApplicationStage::TRAINING, StoreApplicationStage::MENU]];
        foreach ($back as $n => [$from, $to]) {
            $application = $with($from);
            $place = $this->makePlace($this->makeAgent(), ['application_id' => $application->id, 'owner_phone' => "+99893555010{$n}", 'consent_at' => now(), 'submitted_at' => now(), 'reserved_until' => now()->subDay()]);
            try {
                $pipeline->move($application, $to, $this->office);
                $this->fail("{$from->value} to {$to->value}");
            } catch (StoreAdminException $e) {
                $this->assertSame(['use_return', 422], [$e->reason, $e->status]);
                $this->assertStringContainsString('«Agentga qaytarish»', $e->getMessage());
            }
            $this->artisan('agents:sweep')->assertSuccessful();
            $this->assertSame([$from, null], [$application->refresh()->stage, $place->refresh()->released_at]);

            // Switched off, and once the place is nobody's, it is an application as any other
            config(['agents.enabled' => false]);
            $this->assertSame($to, $pipeline->move($application, $to, $this->office)->stage);
            config(['agents.enabled' => true]);
            $application->refresh()->forceFill(['stage' => $from])->save();
            $place->update(['released_at' => now(), 'release_reason' => AgentPlaceRelease::GIVEN_UP]);
            $this->assertSame($to, $pipeline->move($application, $to, $this->office)->stage);
        }

        // Given to an agent out of the office's own check and not sent by them: nothing of theirs is undone by it
        $application = $with(StoreApplicationStage::REVIEW);
        $this->makePlace($this->makeAgent(), ['application_id' => $application->id, 'owner_phone' => '+998935550188']);
        $this->assertSame(StoreApplicationStage::APPLICATION, $pipeline->move($application, StoreApplicationStage::APPLICATION, $this->office)->stage);

        // Forward as ever
        $application = $with(StoreApplicationStage::DEVICES);
        $this->makePlace($this->makeAgent(), ['application_id' => $application->id, 'owner_phone' => '+998935550199', 'consent_at' => now(), 'submitted_at' => now()]);
        $this->assertSame(StoreApplicationStage::TRAINING, $pipeline->move($application, StoreApplicationStage::TRAINING, $this->office)->stage);
    }
}
