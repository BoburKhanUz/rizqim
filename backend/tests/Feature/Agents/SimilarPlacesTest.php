<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Enums\StoreApplicationStage;
use App\Enums\StoreStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AccessFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** Plan 6, no. 9: an agent learns that a restaurant is taken, and nothing of by whom. */
class SimilarPlacesTest extends TestCase
{
    use AccessFixtures;
    use AgentFixtures;
    use RefreshDatabase;

    private Agent $agent;

    private Agent $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->agent = $this->makeAgent();
        $this->other = $this->makeAgent(name: 'Boshqa Agent');
    }

    private function similar(string $name, array $point = []): TestResponse
    {
        return $this->agentJson($this->agent, 'GET', 'similar?' . http_build_query(['name' => $name] + $point));
    }

    private function reserve(string $name, array $with = [], ?Agent $agent = null): \App\Domain\Agents\Models\AgentPlace
    {
        static $n = 0;

        return $this->makePlace($agent ?? $this->other, ['name' => $name, 'owner_phone' => '+99893111' . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'owner_name' => 'Karim aka', 'consent_at' => now(), ...$with]);
    }

    public function test_it_says_what_is_taken_and_not_by_whom(): void
    {
        $this->travelTo('2027-03-01 09:00:00');
        $this->reserve('Барака Ошхонаси', ['address' => "Bog' ko'chasi, 1", 'reserved_until' => '2027-03-09 18:59:59']);
        $this->makeStore("Baraka oshxonasi №2");
        $answer = $this->similar('baraka osh');
        AgentContract::assertAnswers('agents.similar', $answer);
        $this->assertEqualsCanonicalizing([
            ['name' => 'Барака Ошхонаси', 'address' => "Bog' ko'chasi, 1", 'badge' => 'band', 'until' => '2027-03-09'],
            ['name' => 'Baraka oshxonasi №2', 'address' => null, 'badge' => 'ulangan', 'until' => null],
        ], $answer->json('data.places'));
        AgentContract::assertAnswers('agents.similar.empty', $this->similar('Chorsu choyxonasi'));
        // What is typed may be longer than the name
        $this->similar('Baraka oshxonasi №2, Chorsu')->assertJsonCount(2, 'data.places');
    }

    public function test_three_letters_at_least(): void
    {
        AgentContract::assertAnswers('agents.similar.422.name_short', $this->similar("o'- s"));
    }

    public function test_only_what_is_really_taken_is_shown(): void
    {
        $this->reserve('Baraka bir', ['consent_at' => null]);
        $this->reserve('Baraka ikki', ['released_at' => now(), 'release_reason' => 'given_up']);
        $this->reserve('Baraka uch', ['reserved_until' => now()->subMinute()]);
        $this->reserve('Baraka meniki', agent: $this->agent);
        $this->reserve("Baraka to'rt", ['submitted_at' => now(), 'application_id' => $this->makeApplication(StoreApplicationStage::REVIEW)->id, 'reserved_until' => now()->addDay()]);
        $store = $this->makeStore('Baraka besh');
        $store->forceFill(['status' => StoreStatus::REJECTED])->save();
        $this->assertSame([["Baraka to'rt", null]], array_map(fn (array $row) => [$row['name'], $row['until']], $this->similar('baraka')->assertOk()->json('data.places')));
    }

    public function test_five_rows_at_most_and_the_nearest_first(): void
    {
        foreach (range(1, 7) as $i) {
            $this->reserve("Baraka {$i}", ['lat' => 41.0 + $i / 100, 'lng' => 69.0]);
        }
        $this->assertSame(['Baraka 7', 'Baraka 6', 'Baraka 5', 'Baraka 4', 'Baraka 3'], array_column($this->similar('baraka', ['lat' => 41.08, 'lng' => 69.0])->json('data.places'), 'name'));
    }

    public function test_a_day_has_an_end(): void
    {
        config(['agents.limits.similar_per_day' => 2]);
        $this->similar('baraka')->assertOk();
        $this->similar('baraka')->assertOk();
        $this->similar('baraka')->assertStatus(429);
    }
}
