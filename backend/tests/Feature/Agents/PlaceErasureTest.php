<?php

namespace Tests\Feature\Agents;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Account\Deletion\DeletionFixtures;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** Somebody an agent wrote down deletes their own account: their name and number go from the places, switched on or off. */
class PlaceErasureTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use DeletionFixtures;
    use RefreshDatabase;
    use SentPlaces;

    public function test_the_owner_and_the_staff_of_a_place_are_forgotten(): void
    {
        $this->setUpAgents();
        $this->setUpDeletion();
        $agent = $this->makeAgent();
        $person = $this->smsCustomer(0, ['phone' => '+998935550022']);
        $staff = ['self' => false, 'name' => 'Dilnoza', 'phone' => $person->phone];
        $work = $this->sentPlace($agent, work: ['staff' => $staff]);
        $owns = $this->sentPlace($agent, ['owner_phone' => $person->phone]);
        config(['agents.enabled' => false]);

        $request = $this->askDeletion($person);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->runDailyJob();

        $before = $work->work;
        $this->assertEquals([...$before, 'staff' => ['self' => false, 'name' => null, 'phone' => null]], $work->refresh()->work);
        $this->assertSame('Karim aka', $work->owner_name);
        $this->assertSame([null, null], [$owns->refresh()->owner_phone, $owns->owner_name]);
        $this->assertSame('Dilnoza', $owns->work['staff']['name']);

        // The agent's phone still has the old copy, and its next sending must not bring them back
        foreach ([$work, $owns] as $place) {
            $this->assertSame(2, $place->version);
        }

        // Sent before that: the office sees what is missing and gives the place back, no restaurant is made of nobody
        config(['agents.enabled' => true]);
        $this->app['auth']->forgetGuards();
        $session = $this->confirmedSession($this->makeMember());
        foreach ([$work, $owns] as $place) {
            $this->approve($place, $session)->assertStatus(422)->assertJsonPath('code', 'incomplete');
        }
        $this->assertFalse($this->adminJson('GET', "/agent-places/{$work->uuid}", $session)->json('data.facts.staff.ok'));

        // Given back, it names whom to ask anew, and is not sent without them
        $this->adminJson('POST', "/agent-places/{$owns->uuid}/return", $session, ['reason' => "Restoran egasi hisobini o'chirgan"])->assertOk();
        $back = $this->agentJson($agent, 'GET', "places/{$owns->uuid}")->assertOk();
        $this->assertContains('consent', array_column($back->json('data.missing'), 'key'));
        $this->agentJson($agent, 'POST', "places/{$owns->uuid}/submit")->assertStatus(422)->assertJsonPath('data.reason', 'incomplete');
    }
}
