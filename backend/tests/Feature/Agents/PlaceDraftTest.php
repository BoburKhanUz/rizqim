<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\StoreApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** PUT /agents/places/{uuid}: the draft, safe to send again on a weak connection, and what another phone number does to a consent. */
class PlaceDraftTest extends TestCase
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

    private function save(string $uuid, array $data, ?Agent $agent = null): TestResponse
    {
        return $this->agentJson($agent ?? $this->agent, 'PUT', "places/{$uuid}", $data);
    }

    private function whole(): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'issiq-taomlar'], ['name' => 'Issiq taomlar']);

        return [
            'name' => 'Baraka oshxonasi', 'kind' => 'canteen', 'address' => "Bog' ko'chasi, 1", 'district_id' => $this->district->id,
            'point' => ['lat' => 41.2756001, 'lng' => 69.2034002, 'seen_lat' => 41.2757, 'seen_lng' => 69.2033, 'seen_accuracy_m' => 15],
            'owner_name' => 'Karim aka', 'owner_phone' => '93 555 00 11', 'tin' => '301234567',
            'menu' => [['key' => 'd1', 'name' => 'Osh', 'price' => 35000, 'category_id' => $category->id], ['key' => 'd2', 'name' => 'Choy', 'price' => null, 'category_id' => null]],
            'work' => ['delivery' => true, 'pickup' => false, 'delivery_fee' => '12000.5', 'open' => '09:00', 'close' => '21:00', 'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => '+998 93 555 00 22']],
        ];
    }

    public function test_a_new_place_is_kept_whole_and_sending_it_again_changes_nothing(): void
    {
        $uuid = (string) Str::uuid();
        $first = $this->save($uuid, $this->whole());
        AgentContract::assertAnswers('agents.update', $first);
        $first->assertJsonPath('data.step', 'draft')->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.owner_phone', '+998935550011')->assertJsonPath('data.work.staff.phone', '+998935550022')
            ->assertJsonPath('data.menu.0.price', '35000.00')->assertJsonPath('data.work.delivery_fee', '12000.50')
            ->assertJsonPath('data.events.0.kind', 'created');
        $this->travel(5)->minutes();
        // The answer was lost: the same once more, with and without the version
        $this->assertSame($first->json('data'), $this->save($uuid, $this->whole())->assertOk()->json('data'));
        $this->assertSame($first->json('data'), $this->save($uuid, ['version' => 1] + $this->whole())->assertOk()->json('data'));
        $place = AgentPlace::query()->sole();
        $this->assertSame([15, 1], [$place->seen_accuracy_m, $place->version]);
        $this->assertSame(1, AuditLog::query()->where('action', 'agents.place_created')->count());
        // Something else under the uuid that is taken
        AgentContract::assertAnswers('agents.update.409.place_exists', $this->save($uuid, ['name' => 'Boshqa', 'kind' => 'cafe']));
    }

    public function test_a_part_changes_only_itself(): void
    {
        $uuid = $this->save((string) Str::uuid(), $this->whole())->json('data.uuid');
        $answer = $this->save($uuid, ['version' => 1, 'address' => 'Yangi manzil'])->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.address', 'Yangi manzil')
            ->assertJsonPath('data.name', 'Baraka oshxonasi')->assertJsonCount(2, 'data.menu');
        $this->assertSame(41.2756001, $answer->json('data.lat'));
        // The same point without where the phone is: what was seen when it was set stays; another point has its own
        $this->save($uuid, ['version' => 2, 'point' => ['lat' => 41.2756001, 'lng' => 69.2034002]])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame(41.2757, AgentPlace::query()->sole()->seen_lat);
        $this->save($uuid, ['version' => 2, 'point' => ['lat' => 41.3, 'lng' => 69.3]])->assertOk()->assertJsonPath('data.version', 3);
        $this->assertNull(AgentPlace::query()->sole()->seen_at);
        // A dish for nothing is a dish without a price
        $this->save($uuid, ['version' => 3, 'menu' => [['key' => 'd1', 'name' => 'Osh', 'price' => 0]]])->assertOk()->assertJsonPath('data.menu.0.price', null);
        $this->save($uuid, ['version' => 4, 'owner_phone' => '', 'point' => null, 'work' => null])->assertOk()->assertJsonPath('data.owner_phone', null)->assertJsonPath('data.lat', null)->assertJsonPath('data.work', null);
    }

    public function test_an_old_version_gets_the_place_as_it_is(): void
    {
        $uuid = $this->save((string) Str::uuid(), $this->whole())->json('data.uuid');
        $this->save($uuid, ['version' => 1, 'name' => 'Baraka 2'])->assertOk();
        $refused = $this->save($uuid, ['version' => 1, 'name' => 'Baraka 3']);
        AgentContract::assertAnswers('agents.update.409.version_changed', $refused);
        $refused->assertJsonPath('data.place.name', 'Baraka 2')->assertJsonPath('data.place.version', 2);
    }

    public function test_another_agents_place_and_one_that_is_not_there_are_the_same_404(): void
    {
        $theirs = $this->makePlace($this->makeAgent());
        $asked = [$this->save($theirs->uuid, ['version' => 1, 'name' => 'Meniki']), $this->save($theirs->uuid, ['name' => 'Meniki', 'kind' => 'cafe']), $this->save((string) Str::uuid(), ['version' => 1, 'name' => 'Meniki'])];
        foreach ($asked as $answer) {
            AgentContract::assertAnswers('agents.404.not_found', $answer);
        }
        $this->assertSame('Sinov oshxonasi', $theirs->refresh()->name);
    }

    public function test_a_day_has_its_number_of_new_places(): void
    {
        config(['agents.limits.places_per_day' => 2]);
        $this->travelTo(now('Asia/Tashkent')->setTime(12, 0));
        $new = fn () => $this->save((string) Str::uuid(), ['name' => 'Joy', 'kind' => 'cafe']);
        $uuid = $new()->assertOk()->json('data.uuid');
        $new()->assertOk();
        AgentContract::assertAnswers('agents.update.429.too_many_places', $new());
        $this->save($uuid, ['version' => 1, 'name' => 'Joy 1'])->assertOk();
        $this->travel(13)->hours();
        $new()->assertOk();
    }

    public function test_what_the_office_has_is_not_changed(): void
    {
        $application = $this->makeApplication(StoreApplicationStage::REVIEW);
        $place = $this->makePlace($this->agent, ['application_id' => $application->id, 'consent_at' => now(), 'submitted_at' => now()]);
        AgentContract::assertAnswers('agents.update.409.not_editable', $this->save($place->uuid, ['version' => 1, 'name' => 'Boshqa nom']));
        $place->update(['released_at' => now(), 'release_reason' => 'given_up']);
        $this->save($place->uuid, ['version' => 1, 'name' => 'Boshqa nom'])->assertStatus(409);
        $this->assertSame('Sinov oshxonasi', $place->refresh()->name);
    }

    public function test_an_unknown_district_or_category_is_said_by_its_field(): void
    {
        $uuid = (string) Str::uuid();
        $this->save($uuid, ['name' => 'Joy', 'kind' => 'cafe', 'district_id' => 999999])->assertStatus(422)->assertJsonValidationErrors('district_id');
        $this->save($uuid, ['name' => 'Joy', 'kind' => 'cafe', 'menu' => [['key' => 'a', 'name' => 'Osh'], ['key' => 'b', 'name' => 'Somsa', 'category_id' => 999999]]])->assertStatus(422)->assertJsonValidationErrors('menu.1.category_id');
        $this->assertSame(0, AgentPlace::query()->count());
    }

    /** Plan 6, no. 8: the consent was this phone's; with another one it ends in the same write */
    public function test_phone_change_ends_consent(): void
    {
        $application = $this->makeApplication();
        $application->update(['checklist' => ['contacted' => ['done_at' => now()->toIso8601String(), 'by' => 1]]]);
        $place = $this->makePlace($this->agent, [
            'application_id' => $application->id, 'owner_phone' => '+998935550011', 'consent_asked_at' => now(), 'consent_via' => 'sms', 'consent_at' => now(), 'consent_terms' => ['words' => 'x'],
            'reserved_until' => now()->addDays(9), 'submitted_at' => now(), 'returned_at' => now(), 'return_reason' => 'x',
        ]);
        // The same number written another way is no change
        $this->save($place->uuid, ['version' => 1, 'owner_phone' => '93 555-00-11'])->assertOk()->assertJsonPath('data.version', 1);
        $this->assertNotNull($place->refresh()->consent_at);

        $this->save($place->uuid, ['version' => 1, 'owner_phone' => '+998935550099'])->assertOk()->assertJsonPath('data.consent', ['asked_at' => null, 'given_at' => null])->assertJsonPath('data.reserved_until', null);
        $place->refresh();
        $this->assertSame([null, null, null, null], [$place->consent_at, $place->consent_terms, $place->submitted_at, $place->consent_via]);
        $application = StoreApplication::query()->sole();
        $this->assertSame(['+998935550099', null], [$application->phone, $application->checklist]);
        $this->assertStringNotContainsString('5550011', (string) AuditLog::query()->get()->toJson());
    }

    public function test_a_half_typed_phone_is_kept_as_it_is(): void
    {
        $this->save((string) Str::uuid(), ['name' => 'Joy', 'kind' => 'cafe', 'owner_phone' => '+998 93 5'])->assertOk()->assertJsonPath('data.owner_phone', '+998 93 5');
    }
}
