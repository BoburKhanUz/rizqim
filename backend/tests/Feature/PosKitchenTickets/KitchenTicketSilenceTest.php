<?php

namespace Tests\Feature\PosKitchenTickets;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Nobody prints the branch's kitchen tickets: the waiter's phone and the panel are told after two minutes, as the other
 * tills are (GET /pos/kitchen-tickets/silent), and told no more once the ticket is on paper or closed.
 */
class KitchenTicketSilenceTest extends TestCase
{
    use KitchenTicketFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPaperKitchen();
        Carbon::setTestNow(now()->startOfSecond());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_silent_till_is_told_to_the_waiter_and_the_panel_until_the_tickets_are_out(): void
    {
        $asked = now()->toJSON();
        $this->waitersOrder();
        $this->assertSame([], $this->toldTo('waiter'));

        $this->travel(119)->seconds();
        $this->assertSame([], $this->toldTo('waiter'));
        $this->travel(2)->seconds();
        $told = [['id' => (int) $this->branch->id, 'name' => $this->branch->name, 'since' => $asked]];
        $this->assertSame($told, $this->toldTo('waiter'));
        $this->assertSame($told, $this->toldTo('owner'), 'the owner, who sees every branch');

        $this->printAll();
        $this->assertSame([], $this->toldTo('waiter'));
        $this->assertSame([], $this->toldTo('owner'));
    }

    public function test_a_ticket_taken_by_a_till_that_says_nothing_counts_and_one_just_taken_does_not(): void
    {
        $this->waitersOrder();
        $this->travel(3)->minutes();
        foreach ($this->tickets() as $ticket) {
            $this->terminal('POST', "/{$ticket['request_id']}/claim")->assertOk()->assertJsonPath('data.claimed', true);
        }
        $this->assertSame([], $this->toldTo('waiter'), 'on its way to the paper');

        $this->travel(61)->seconds();
        $this->assertCount(1, $this->toldTo('waiter'));
        foreach ($this->tickets() as $ticket) {
            $this->terminal('POST', "/{$ticket['request_id']}/dismiss")->assertOk();
        }
        $this->assertSame([], $this->toldTo('waiter'), 'the cashier told the kitchen');

        // Taken, and the till was cut off at once
        $this->waitersOrder(['table_id' => null, 'channel' => 'pos_takeaway']);
        $this->travel(3)->minutes();
        foreach ($this->tickets() as $ticket) {
            $this->terminal('POST', "/{$ticket['request_id']}/claim")->assertOk();
        }
        $this->assertSame([], $this->toldTo('waiter'));
        $this->till['device']->forceFill(['revoked_at' => now()])->save();
        $this->assertCount(1, $this->toldTo('waiter'));
    }

    public function test_a_cancelled_order_and_a_forgotten_ticket_are_no_news(): void
    {
        $order = $this->waitersOrder();
        $this->travel(5)->minutes();
        $this->assertCount(1, $this->toldTo('waiter'));
        $order->forceFill(['status' => 'canceled'])->save();
        $this->assertSame([], $this->toldTo('waiter'));

        $this->waitersOrder(['table_id' => null, 'channel' => 'pos_takeaway']);
        $this->travel(181)->minutes();
        $this->assertSame([], $this->toldTo('owner'));
    }

    public function test_each_sees_only_their_branches(): void
    {
        $this->waitersOrder();
        $this->travel(3)->minutes();

        $this->withBearer(null);
        $this->actingAs($this->owner, 'sanctum');
        $uri = '/api/v1/pos/kitchen-tickets/silent?branch_id=';
        $this->getJson($uri . $this->otherBranch->id)->assertOk()->assertJsonPath('data.silent', false)->assertJsonPath('data.branches', []);
        $this->getJson($uri . $this->branch->id)->assertOk()->assertJsonPath('data.silent', true);
        $this->getJson($uri . '999999')->assertNotFound();
        $this->getJson($uri . 'x')->assertUnprocessable();
        // The waiter's phone: its own branch, whatever it asks for
        $this->waiterAs('GET', '/pos/kitchen-tickets/silent?branch_id=' . $this->otherBranch->id)->assertForbidden();
        // A till's own token is not a person
        $this->terminal('GET', '/silent')->assertUnauthorized();
    }

    /**
     * @return list<array{id: int, name: string, since: string}>
     */
    private function toldTo(string $who): array
    {
        if ($who === 'waiter') {
            $answer = $this->waiterAs('GET', '/pos/kitchen-tickets/silent');
        } else {
            $this->withBearer(null);
            $answer = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pos/kitchen-tickets/silent');
            app('auth')->forgetGuards();
        }
        $data = $answer->assertOk()->json('data');
        $this->assertSame($data['branches'] !== [], $data['silent']);

        return $data['branches'];
    }
}
