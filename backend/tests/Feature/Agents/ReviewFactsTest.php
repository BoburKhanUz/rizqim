<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Enums\PlatformRole;
use App\Enums\StoreApplicationStage;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** What the office is shown before it decides: facts to look at, none of which refuses, and none of which an agent sees. */
class ReviewFactsTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;
    use SentPlaces;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareSentPlaces();
    }

    private function facts(string $uuid, string $token): array
    {
        $answer = $this->adminJson('GET', "/agent-places/{$uuid}", $token);
        AgentContract::assertAnswers('admin.agent_place', $answer);

        return $answer->json('data.facts');
    }

    public function test_a_place_in_order(): void
    {
        $agent = $this->makeAgent();
        $place = $this->sentPlace($agent);
        $place->update(['seen_lat' => $place->lat + 0.0009, 'seen_lng' => $place->lng, 'seen_accuracy_m' => 12, 'seen_at' => now()]);
        $place->record(AgentPlaceEventKind::CREATED, $agent->user);
        $place->record(AgentPlaceEventKind::CONSENTED);
        $root = $this->signIn($this->makeMember());

        $answer = $this->adminJson('GET', "/agent-places/{$place->uuid}", $root);
        AgentContract::assertAnswers('admin.agent_place', $answer);
        $data = $answer->json('data');
        $this->assertSame([true, true, true, true, true], array_column($data['facts'], 'ok'));
        $this->assertSame([100, 12], [$data['facts']['point']['metres'], $data['facts']['point']['accuracy_m']]);
        $this->assertSame(['sms', 'Sinov matni', false], [$data['facts']['consent']['via'], $data['facts']['consent']['words'], $data['facts']['consent']['phone_had_consent_before']]);
        $this->assertSame([2, 2, null], [$data['facts']['menu']['dishes'], $data['facts']['menu']['with_price'], $data['facts']['menu']['min']]);
        $this->assertSame(['Issiq taomlar', 'Issiq taomlar'], array_column($data['menu'], 'category'));
        $this->assertSame([['created', 'Sardor Agent'], ['consented', null]], array_map(fn (array $event) => [$event['kind'], $event['by']], $data['events']));
        $this->assertSame(['review', 'agent', null], [$data['application']['stage'], $data['application']['source'], $data['application']['store_id']]);

        // A superadmin sees the phones, and it is written down; the sales team sees them masked
        $this->assertSame(substr($place->owner_phone, -4), substr(str_replace(' ', '', $data['owner_phone']), -4));
        $this->assertStringNotContainsString('*', $data['owner_phone'] . $data['work']['staff']['phone'] . $data['facts']['staff']['phone']);
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.pii.revealed')->count());
        $masked = $this->adminJson('GET', "/agent-places/{$place->uuid}", $this->signIn($this->makeMember(PlatformRole::SALES)))->assertOk();
        foreach (['data.owner_phone', 'data.work.staff.phone', 'data.facts.staff.phone'] as $path) {
            $this->assertStringContainsString('***', $masked->json($path));
        }
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.pii.revealed')->count());
        $this->adminJson('GET', '/agent-places/0198c0de-0000-4000-8000-00000000dead', $root)->assertNotFound();
    }

    public function test_what_there_is_to_look_at(): void
    {
        $root = $this->signIn($this->makeMember());
        $agent = $this->makeAgent();
        $place = $this->sentPlace($agent);

        // Nobody knows where the agent was: shown, as one who stood far away is
        $this->assertSame(['ok' => false, 'metres' => null, 'accuracy_m' => null, 'seen_at' => null], $this->facts($place->uuid, $root)['point']);
        $place->update(['seen_lat' => $place->lat + 0.01, 'seen_lng' => $place->lng, 'seen_at' => now()]);
        $this->assertTrue($this->facts($place->uuid, $root)['point']['ok']);
        foreach (['agents_point_radius_m' => '777', 'agents_min_dishes' => '3'] as $key => $value) {
            Setting::query()->create(['key' => $key, 'value' => $value, 'group' => 'agents']);
        }
        Cache::flush();
        $facts = $this->facts($place->uuid, $root);
        $this->assertSame([false, 1112], [$facts['point']['ok'], $facts['point']['metres']]);
        $this->assertSame(['ok' => false, 'dishes' => 2, 'with_price' => 2, 'min' => 3], $facts['menu']);
        // The agent learns neither the distance nor the limit
        $theirs = (string) $this->agentJson($agent, 'GET', "places/{$place->uuid}")->getContent();
        foreach (['777', '1112', 'metres', 'accuracy', 'seen'] as $word) {
            $this->assertStringNotContainsString($word, $theirs);
        }

        // The phone has agreed once already, and the staff work elsewhere
        $this->makePlace($this->makeAgent(), ['owner_phone' => $place->owner_phone, 'consent_at' => now()->subMonth(), 'released_at' => now(), 'release_reason' => AgentPlaceRelease::EXPIRED]);
        User::query()->create(['name' => 'Xodim', 'role' => UserRole::WAITER, 'phone' => $place->work['staff']['phone']]);
        $facts = $this->facts($place->uuid, $root);
        $this->assertSame([false, true, false, true], [$facts['consent']['ok'], $facts['consent']['phone_had_consent_before'], $facts['staff']['ok'], $facts['staff']['employee_elsewhere']]);

        $this->assertFalse($facts['staff']['is_agent']);

        $row = $this->adminJson('GET', '/agent-places', $root)->assertOk()->json('data.places.0');
        $this->assertSame([0, 4], [$row['duplicates'], $row['warnings']]);
        // Nothing of it refuses
        $this->approve($place, $this->confirmedSession($this->makeMember()))->assertOk();
    }

    public function test_an_applicant_who_is_not_who_agreed_is_shown_beside_them(): void
    {
        $root = $this->signIn($this->makeMember());
        $place = $this->sentPlace($this->makeAgent(), source: 'website');
        $this->assertSame([true, null], [($facts = $this->facts($place->uuid, $root)['consent'])['ok'], $facts['applicant']]);
        $place->application->update(['phone' => '+998935550099', 'owner_name' => 'Saytdan Odam']);
        $facts = $this->facts($place->uuid, $root)['consent'];
        $this->assertSame([false, 'Saytdan Odam', '+998935550099'], [$facts['ok'], $facts['applicant']['name'], str_replace(' ', '', $facts['applicant']['phone'])]);
        $this->assertStringContainsString('***', $this->facts($place->uuid, $this->signIn($this->makeMember(PlatformRole::SALES)))['consent']['applicant']['phone']);
        // The restaurant is of who agreed: that is what the office has looked at
        $this->approve($place, $this->confirmedSession($this->makeMember()))->assertOk();
        $this->assertSame([$place->owner_phone, 'Karim aka', '+998935550099'], [$this->staffOf($place)->phone, $this->staffOf($place)->name, $place->application->refresh()->phone]);
    }

    public function test_a_place_renamed_after_the_consent_is_shown_with_the_name_then(): void
    {
        $root = $this->signIn($this->makeMember());
        $place = $this->sentPlace($this->makeAgent(), ['name' => 'Baraka oshxonasi', 'consent_terms' => ['words' => 'Sinov matni', 'place' => 'Baraka oshxonasi']]);
        $facts = fn () => array_intersect_key($this->facts($place->uuid, $root)['consent'], ['ok' => 1, 'asked_name' => 1]);
        $this->assertSame(['ok' => true, 'asked_name' => null], $facts());
        // The same name to anybody who reads it
        $place->update(['name' => 'BARAKA  Oshxonasi']);
        $this->assertSame(['ok' => true, 'asked_name' => null], $facts());
        $place->update(['name' => 'Yulduz kafesi']);
        $this->assertSame(['ok' => false, 'asked_name' => 'Baraka oshxonasi'], $facts());
    }

    public function test_staff_who_are_an_agent_are_a_warning(): void
    {
        $agent = $this->makeAgent();
        $place = $this->sentPlace($agent, work: ['staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => $agent->phone]]);
        $facts = $this->facts($place->uuid, $this->signIn($this->makeMember()));
        $this->assertSame([false, true, false], [$facts['staff']['ok'], $facts['staff']['is_agent'], $facts['staff']['employee_elsewhere']]);
        $this->assertSame([true, false], [$facts['consent']['ok'], $facts['consent']['is_agent']]);
    }

    public function test_an_agents_second_number_is_a_warning_by_its_telegram(): void
    {
        $agent = $this->makeAgent();
        $place = $this->sentPlace($agent);
        $root = $this->signIn($this->makeMember());
        $second = User::factory()->create(['phone' => $place->owner_phone, 'telegram_id' => (string) $agent->telegram_id]);
        $seen = fn () => [($facts = $this->facts($place->uuid, $root))['consent']['ok'], $facts['consent']['is_agent'], $facts['staff']['ok'], $facts['staff']['is_agent']];
        $this->assertSame([false, true, true, false], $seen());
        $second->update(['phone' => $place->work['staff']['phone']]);
        $this->assertSame([true, false, false, true], $seen());
    }

    public function test_what_looks_like_it_already(): void
    {
        $root = $this->signIn($this->makeMember());
        $place = $this->sentPlace($this->makeAgent(), ['name' => "Lag'mon markazi", 'tin' => '305000001']);
        $near = fn (int $metres) => ['latitude' => $place->lat + $metres / 111_195, 'longitude' => $place->lng];
        $store = function (string $name, array $point, array $with = []) {
            $store = Store::create(['name' => $name, 'status' => 'active', 'is_active' => true, ...$with]);
            Branch::create(['store_id' => $store->id, 'region_id' => $this->region->id, 'district_id' => $this->district->id, 'name' => 'Filial', 'address' => $name . " ko'chasi", 'radius_km' => 5, 'is_active' => true, ...$point]);

            return $store;
        };
        $store('Лағмон маркази', $near(400));
        $store('Qo\'shni', $near(20));
        $store('Uzoqdagi', $near(300));
        $store("LAG'MON MARKAZI", $near(5000));
        $store('Rad etilgan', $near(0), ['status' => 'rejected']);
        $store('Bir egasining', $near(9000), ['tin' => '305000001']);
        // Two applications, one of them already somebody's place, and a place without an application
        foreach ([['website', 'Saytdan'], ['website', "Lag'mon Markazi"]] as $i => [$source, $name]) {
            $application = $this->makeApplication(source: $source);
            $application->forceFill(['name' => $name, 'phone' => $i === 0 ? $place->owner_phone : '+998930000001'])->save();
        }
        $this->makePlace($this->makeAgent(), ['name' => 'Boshqa agentniki', 'application_id' => $application->id, 'lat' => $near(30)['latitude'], 'lng' => $place->lng]);
        $this->makeApplication(StoreApplicationStage::REJECTED, 'website')->forceFill(['phone' => $place->owner_phone])->save();

        $rows = $this->facts($place->uuid, $root)['duplicates'];
        $this->assertFalse($rows['ok']);
        $this->assertEqualsCanonicalizing([
            ['store', 'Лағмон маркази', 400, ['name']],
            ['store', "Qo'shni", 20, ['point']],
            ['store', 'Bir egasining', 9000, ['tin']],
            ['application', 'Saytdan', null, ['phone']],
            ['place', 'Boshqa agentniki', 30, ['point']],
        ], array_map(fn (array $row) => [$row['kind'], $row['name'], $row['metres'], $row['same']], $rows['rows']));
    }

    /** The list asks for all of its places at once, and says of each what its own page says. */
    public function test_the_queue_costs_the_same_however_long_it_is(): void
    {
        $token = $this->signIn($this->makeMember());
        $agent = $this->makeAgent();
        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);
        $add = function (int $n) use ($agent, $blocked): void {
            foreach ([$agent, $blocked] as $of) {
                // Two on one doorstep, by one name and taxpayer, and one whose staff and owner are known already
                $first = $this->sentPlace($of, ['name' => "Juft {$n}", 'tin' => (string) (305000000 + $of->id * 100 + $n)]);
                $this->sentPlace($of, ['name' => "JUFT {$n}", 'tin' => $first->tin, 'lat' => $first->lat, 'lng' => $first->lng]);
                $third = $this->sentPlace($of, work: ['staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => '+99893111' . (1000 + $of->id * 100 + $n)]]);
                User::query()->create(['name' => 'Xodim', 'role' => UserRole::WAITER, 'phone' => $third->work['staff']['phone']]);
                $this->makePlace($agent, ['owner_phone' => $third->owner_phone, 'consent_at' => now(), 'released_at' => now(), 'release_reason' => AgentPlaceRelease::EXPIRED]);
                $this->makeApplication(source: 'website')->forceFill(['name' => $of === $agent ? mb_strtoupper($third->name) : 'Boshqa'])->save();
                $store = Store::create(['name' => $third->name, 'status' => 'active', 'is_active' => true, 'tin' => $first->tin]);
                Branch::create(['store_id' => $store->id, 'region_id' => $this->region->id, 'district_id' => $this->district->id, 'name' => 'Filial', 'address' => 'Sinov', 'radius_km' => 5, 'is_active' => true, 'latitude' => $third->lat, 'longitude' => $third->lng]);
            }
            // Approved since: the name of who takes the orders is on the account alone
            $this->approvedPlace($blocked);
        };
        $ask = function (string $queue) use ($token): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $answer = $this->adminJson('GET', "/agent-places?queue={$queue}", $token)->assertOk();
            DB::disableQueryLog();

            // Without the session's own, which is written to once a second
            return [count(array_filter(DB::getQueryLog(), fn (array $query) => !str_contains($query['query'], 'personal_access_tokens'))), $answer->json('data.places')];
        };
        $add(1);
        $ask('check');
        $few = array_map(fn (string $queue) => $ask($queue)[0], ['check', 'unassigned']);
        foreach ([2, 3, 4] as $n) {
            $add($n);
        }
        foreach (['check' => 24, 'unassigned' => 16] as $queue => $count) {
            [$queries, $rows] = $ask($queue);
            $this->assertCount($count, $rows);
            $this->assertSame($few[$queue === 'check' ? 0 : 1], $queries, $queue);
            foreach ($rows as $row) {
                $facts = $this->facts($row['uuid'], $token);
                $this->assertSame([count($facts['duplicates']['rows']), count(array_filter(array_diff_key($facts, ['duplicates' => 1]), fn (array $fact) => !$fact['ok']))], [$row['duplicates'], $row['warnings']], $row['name']);
            }
            $this->assertGreaterThan(1, count(array_unique(array_column($rows, 'duplicates'))));
            $this->assertGreaterThan(1, count(array_unique(array_column($rows, 'warnings'))));
        }
    }

    public function test_a_queue_shows_the_two_hundred_that_wait_longest(): void
    {
        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);
        foreach (range(1, 202) as $n) {
            $places[] = $this->makePlace($blocked)->uuid;
        }
        $answer = $this->adminJson('GET', '/agent-places?queue=unassigned', $this->signIn($this->makeMember()))->assertJsonPath('data.counts.unassigned', 202);
        $this->assertSame(array_slice($places, 0, 200), array_column($answer->json('data.places'), 'uuid'));
    }

    public function test_the_two_queues(): void
    {
        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $works = $this->makeAgent();
        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov'], 'Bloklangan Agent');
        $new = $this->sentPlace($works);
        $old = $this->sentPlace($blocked, ['submitted_at' => now()->subDays(2)]);
        $draft = $this->makePlace($blocked);
        $this->makePlace($works);
        $this->makePlace($blocked, ['released_at' => now(), 'release_reason' => AgentPlaceRelease::GIVEN_UP]);
        $this->makePlace($blocked, ['application_id' => $this->makeApplication(StoreApplicationStage::ACTIVE)->id]);

        $check = $this->adminJson('GET', '/agent-places', $token);
        AgentContract::assertAnswers('admin.agent_places.check', $check);
        $this->assertSame([$old->uuid, $new->uuid], array_column($check->json('data.places'), 'uuid'));
        $this->assertSame(['check' => 2, 'unassigned' => 2], $check->json('data.counts'));
        $unassigned = $this->adminJson('GET', '/agent-places?queue=unassigned', $token);
        AgentContract::assertAnswers('admin.agent_places.unassigned', $unassigned);
        $this->assertSame([$old->uuid, $draft->uuid], array_column($unassigned->json('data.places'), 'uuid'));
        $this->assertSame(['id' => $blocked->id, 'name' => 'Bloklangan Agent', 'state' => 'blocked'], $unassigned->json('data.places.0.agent'));
        $this->adminJson('GET', '/agent-places?queue=all', $token)->assertJsonValidationErrors('queue');
    }
}
