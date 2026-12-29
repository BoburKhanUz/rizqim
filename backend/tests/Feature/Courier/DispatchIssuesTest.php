<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.2, 7.3): the sync issues of the store and what the staff decide about them.
 */
class DispatchIssuesTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    private User $second;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    private function issueOf(Delivery $delivery): CourierSyncIssue
    {
        return CourierSyncIssue::query()->where('delivery_id', $delivery->id)->orderByDesc('id')->first() ?? $this->fail('No issue was opened');
    }

    private function resolve(CourierSyncIssue $issue, string $decision, ?string $note = null, ?User $staff = null): TestResponse
    {
        return $this->dispatch($staff ?? $this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => $decision, 'note' => $note]);
    }

    /** The courier delivered offline an order that had been given to somebody else meanwhile. */
    private function deliveredAfterReassign(): Delivery
    {
        $delivery = $this->assigned();
        $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        $at = now();
        $this->travel(60)->seconds();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->act($this->phone, 'delivered', $delivery, [], $at->addSeconds(30), offline: true);

        return $delivery->refresh();
    }

    public function test_the_open_issues_come_oldest_first_and_the_resolved_ones_latest_first(): void
    {
        $first = $this->issueOf($this->deliveredAfterReassign());
        $this->travel(5)->seconds();
        $second = $this->issueOf($this->deliveredAfterReassign());

        $open = $this->dispatch($this->manager, 'GET', 'issues')->assertOk();
        CourierContract::assertMatches('dispatch.issues', $open->json());
        $this->assertSame([$first->uuid, $second->uuid], array_column($open->json('data.issues'), 'uuid'));
        $this->assertSame(['not_assigned', ['id' => $this->courier->id, 'name' => $this->courier->name], ['mark_delivered', 'dismiss']],
            [$open->json('data.issues.0.reason'), $open->json('data.issues.0.courier'), $open->json('data.issues.0.decisions')]);
        $this->assertSame([], $this->dispatch($this->manager, 'GET', 'issues?resolved=1')->assertOk()->json('data.issues'));

        $this->resolve($first, 'dismiss')->assertOk();
        $this->travel(5)->seconds();
        $this->resolve($second, 'dismiss')->assertOk();
        $this->assertSame([], $this->dispatch($this->manager, 'GET', 'issues')->assertOk()->json('data.issues'));
        $this->assertSame([$second->uuid, $first->uuid], array_column($this->dispatch($this->manager, 'GET', 'issues?resolved=1')->assertOk()->json('data.issues'), 'uuid'));
    }

    public function test_dismissing_an_issue_changes_nothing_else(): void
    {
        $delivery = $this->deliveredAfterReassign();
        $issue = $this->issueOf($delivery);

        $answer = $this->resolve($issue, 'dismiss', 'Kuryer bilan gaplashildi')->assertOk();

        CourierContract::assertMatches('dispatch.issue_resolve', $answer->json());
        $this->assertSame(['dismiss', ['id' => $this->manager->id, 'name' => $this->manager->name], 'Kuryer bilan gaplashildi'],
            [$answer->json('data.decision'), $answer->json('data.resolved_by'), $answer->json('data.note')]);
        $this->assertSame([$this->second->id, 'courier_assigned'], [$delivery->refresh()->courier_id, $delivery->order->refresh()->status->value]);
        $audit = AuditLog::query()->where('action', 'delivery.issue_resolved')->sole();
        $this->assertSame(['dismiss', (int) $this->manager->id], [$audit->payload_json['decision'], (int) $audit->user_id]);
        $this->assertArrayNotHasKey('note', $audit->payload_json, 'the words are on the issue, where an account erasure reaches them');

        $again = $this->resolve($issue, 'mark_delivered')->assertStatus(409);
        $this->assertSame(CourierContract::response('dispatch.issue_resolve.409.already_resolved'), $again->json());
    }

    public function test_marked_delivered_the_order_is_the_couriers_who_delivered_it(): void
    {
        // The kitchen's "ready" is not asked of food that is with the customer
        $this->settings(['pickup_requires_ready' => true]);
        $this->kitchenDisplay();
        $delivery = $this->deliveredAfterReassign();

        $this->resolve($this->issueOf($delivery), 'mark_delivered')->assertOk()->assertJsonPath('data.decision', 'mark_delivered');

        $delivery->refresh();
        $this->assertSame(['delivered', $this->courier->id], [$delivery->state->value, $delivery->courier_id]);
        $this->assertSame(['delivered', $this->courier->id], [$delivery->order->refresh()->status->value, (int) $delivery->order->courier_id]);
        $this->assertSame([], $this->issues($delivery));
    }

    public function test_an_order_released_or_still_theirs_is_delivered_too(): void
    {
        foreach (['released', 'too_old'] as $case) {
            $delivery = $this->assigned();
            $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
            $at = now();
            if ($case === 'released') {
                $this->travel(60)->seconds();
                $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/release")->assertOk();
                $this->act($this->phone, 'delivered', $delivery, [], $at->addSeconds(30), offline: true);
            } else {
                $this->travel(73)->hours();
                $this->act($this->phone, 'delivered', $delivery, [], $at->addSeconds(30), offline: true);
            }
            $issue = $this->issueOf($delivery);

            $this->resolve($issue, 'mark_delivered')->assertOk();
            $this->assertSame(['delivered', $this->courier->id], [$delivery->refresh()->state->value, $delivery->courier_id], $case);
        }
    }

    public function test_a_hand_over_that_never_happened_is_delivered_by_the_one_who_had_the_food(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $at = now();
        $this->travel(60)->seconds();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->act($this->phone, 'delivered', $delivery, [], $at->addSeconds(30), offline: true);

        $this->resolve($this->issueOf($delivery), 'mark_delivered')->assertOk();

        $this->assertSame(['delivered', $this->courier->id, false], [$delivery->refresh()->state->value, $delivery->courier_id, $delivery->handover_pending]);
    }

    public function test_only_the_decisions_of_the_issue_are_taken(): void
    {
        $delivery = $this->deliveredAfterReassign();
        $issue = $this->issueOf($delivery);
        $answer = $this->resolve($issue, 'cash_kept')->assertStatus(422);
        $this->assertSame(CourierContract::response('dispatch.issue_resolve.422.decision_not_allowed'), $answer->json());

        // Cancelled since: it cannot be delivered any more
        $this->setStatus($delivery->order, $this->manager, 'canceled')->assertOk();
        $offered = ['cash_kept', 'cash_returned', 'dismiss'];
        $this->assertSame($offered, $this->dispatch($this->manager, 'GET', 'issues')->assertOk()->json('data.issues.0.decisions'), 'the list offers what resolve() takes');
        $this->resolve($issue, 'mark_delivered')->assertStatus(422)->assertJsonPath('data.decisions', $offered);
        $this->assertSame('canceled', $delivery->order->refresh()->status->value);
        $this->resolve($issue, 'dismiss')->assertOk();
    }

    public function test_the_cash_of_a_cancelled_order_is_decided(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $at = now();
        $this->travel(60)->seconds();
        $this->setStatus($delivery->order, $this->manager, 'canceled')->assertOk();
        $this->act($this->phone, 'delivered', $delivery, [], $at->addSeconds(30), offline: true);

        $this->resolve($this->issueOf($delivery), 'cash_kept', "Pul kassada")->assertOk()->assertJsonPath('data.reason', 'order_canceled');
        $this->assertSame('canceled', $delivery->order->refresh()->status->value);
    }

    public function test_another_stores_or_branchs_issue_is_not_found(): void
    {
        $issue = $this->issueOf($this->deliveredAfterReassign());
        $store = $this->makeStore('Boshqa');
        $this->courierApp(true, $store);

        foreach ([$this->makeStaff(UserRole::OWNER, null, $store), $this->makeStaff(UserRole::MANAGER, $this->otherBranch)] as $stranger) {
            $this->assertSame([], $this->dispatch($stranger, 'GET', 'issues')->assertOk()->json('data.issues'));
            $answer = $this->resolve($issue, 'dismiss', null, $stranger)->assertStatus(404);
            $this->assertSame(CourierContract::response('dispatch.issue_resolve.404.not_found'), $answer->json());
        }
        $this->assertNull($issue->refresh()->resolved_at);
    }

    /**
     * Review, minor 8: who the order is delivered by, wherever it had got to. $state: how far the second courier (B) is with
     * it when A's op comes. A says they had it and handed it over: it is A's, and food that B has taken since stays with B (K2-FM2).
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3?: bool}>
     */
    public static function whose(): array
    {
        return [
            'offered to B' => ['offered', 'delivered', 'A'],
            'accepted by B' => ['accepted', 'delivered', 'A'],
            'accepted by B, A is only at the door' => ['accepted', 'arrived', 'A'],
            'accepted by B, A could not deliver it' => ['accepted', 'failed', 'B'],
            'B has another food' => ['picked_up', 'delivered', 'A', true],
            'B is at the door with another food' => ['at_customer', 'delivered', 'A', true],
            'B could not deliver theirs' => ['failed', 'delivered', 'A', true],
            'nobody has it' => ['released', 'delivered', 'A'],
            'handed over on the way, not taken yet' => ['handover', 'delivered', 'A'],
            'handed over on the way, A brought the food back' => ['handover', 'returned', 'B'],
            'handed over, and B has taken food too' => ['handed', 'delivered', 'A', true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('whose')]
    public function test_marked_delivered_the_order_is_whose_the_food_was(string $state, string $op, string $whose, bool $left = false): void
    {
        $this->customer->update(['telegram_id' => '5009']);
        $second = $this->phone($this->second);
        $this->startShift($second)->assertOk();
        $delivery = $this->bring($this->phone, $this->assigned(), in_array($state, ['handover', 'handed'], true) ? 'picked_up' : 'accepted');
        $at = now();
        $this->travel(60)->seconds();
        if ($state === 'released') {
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/release")->assertOk();
        } else {
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
            if ($state === 'handed') {
                $this->assertSame('applied', $this->act($second, 'picked_up', $delivery)['status']);
            } elseif ($state !== 'handover') {
                $this->bring($second, $delivery, $state);
            }
        }
        $this->assertSame('not_assigned', $this->act($this->phone, $op, $delivery, $op === 'failed' ? ['reason' => 'absent'] : [], $at->addSeconds(30), offline: true)['reason']);
        $courier = $whose === 'A' ? $this->courier : $this->second;
        $told = $this->notifier();
        $this->setUpMessages();

        $this->resolve($this->issueOf($delivery), 'mark_delivered')->assertOk();

        $order = $delivery->refresh()->order->refresh();
        $this->assertSame(['delivered', $courier->id, 'delivered', $courier->id], [$order->status->value, (int) $order->courier_id, $delivery->state->value, $delivery->courier_id]);
        $this->assertSame([$left ? $this->second->id : null, false, false], [$delivery->cash_held_by, $delivery->handover_pending, $delivery->return_pending]);
        $this->assertSame(1, array_count_values($this->events($delivery))['delivered']);
        $this->assertSame([], $this->issues($delivery));
        // B, from whom it was taken, hears of it; the customer that the order was delivered, and of no change of couriers
        $this->assertSame($whose === 'A' && $state !== 'released', $told->getArrayCopy() !== [] && str_ends_with($told[0], ":{$this->second->id}"), json_encode($told->getArrayCopy()));
        $this->assertCount(1, $sent = $this->telegram('sendMessage', '5009'));
        $this->assertStringContainsString('yetkazildi', $sent[0]['text']);
    }

    /** Two couriers are two questions: the order goes to the one whose "delivered" is decided about, not to whoever was late first. */
    public function test_each_courier_has_an_issue_of_their_own(): void
    {
        $third = $this->makeStaff(UserRole::COURIER, $this->branch);
        $second = $this->phone($this->second);
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $at = now();
        $this->startShift($second)->assertOk();
        $this->travel(60)->seconds();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->bring($second, $delivery, 'accepted');
        $this->travel(60)->seconds();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $third->id])->assertOk();

        $this->act($this->phone, 'arrived', $delivery, [], $at->copy()->addSeconds(30), offline: true);
        $this->act($second, 'delivered', $delivery, [], $at->copy()->addSeconds(90), offline: true);
        $this->assertSame(['not_assigned:arrived', 'not_assigned:delivered'], $this->issues($delivery));
        // A later word joins the issue of its courier
        $this->act($this->phone, 'arrived', $delivery, [], $at->copy()->addSeconds(40), offline: true);
        $this->assertCount(2, $this->issues($delivery));

        $this->resolve(CourierSyncIssue::query()->where('delivery_id', $delivery->id)->where('courier_id', $this->second->id)->sole(), 'mark_delivered')->assertOk();
        $this->assertSame(['delivered', $this->second->id], [$delivery->refresh()->state->value, $delivery->courier_id]);
    }

    public function test_an_order_that_cannot_go_to_its_courier_is_refused_and_nothing_changes(): void
    {
        $manager = $this->manager;
        foreach (['blocked', 'removed', 'moved to another branch'] as $case) {
            $gone = $this->makeStaff(UserRole::COURIER, $this->branch);
            $this->phone = $this->phone($gone);
            $courier = $this->courier;
            $this->courier = $gone;
            $this->startShift($this->phone)->assertOk();
            $delivery = $this->assigned($gone);
            $this->courier = $courier;
            $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
            $at = now();
            $this->travel(60)->seconds();
            $this->dispatch($manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
            $this->act($this->phone, 'delivered', $delivery, [], $at->addSeconds(30), offline: true);
            match ($case) {
                'blocked' => $gone->forceFill(['blocked_at' => now()])->save(),
                'removed' => $gone->retireFromStore(),
                default => $gone->forceFill(['branch_id' => $this->otherBranch->id])->save(),
            };
            $issue = $this->issueOf($delivery);
            $version = $delivery->refresh()->version;

            $this->resolve($issue, 'mark_delivered', null, $manager)->assertStatus(422)->assertJsonPath('data.reason', 'courier_unavailable');

            $this->assertSame(['courier_assigned', $this->second->id, $version, null],
                [$delivery->order->refresh()->status->value, (int) $delivery->order->courier_id, $delivery->refresh()->version, $issue->refresh()->resolved_at], $case);
            if ($case === 'moved to another branch') {
                $this->resolve($issue, 'mark_delivered', null, $this->owner)->assertOk();
                $this->assertSame($gone->id, $delivery->refresh()->courier_id, 'the owner gives orders to the whole store');
            } else {
                $this->resolve($issue, 'dismiss', null, $manager)->assertOk();
            }
        }
    }

    public function test_an_order_finished_meanwhile_is_left_as_it_is(): void
    {
        $delivery = $this->deliveredAfterReassign();
        $issue = $this->issueOf($delivery);
        $this->setStatus($delivery->order, $this->owner, 'on_the_way')->assertOk();
        $this->setStatus($delivery->order, $this->owner, 'delivered')->assertOk();
        // It cannot be delivered twice; whose the customer's cash is may still be said
        $this->resolve($issue, 'mark_delivered')->assertStatus(422)->assertJsonPath('data.decisions', ['dismiss', 'cash_kept']);
        $this->resolve($issue, 'cash_kept')->assertOk();
        $this->assertSame(['delivered', $this->second->id], [$delivery->refresh()->state->value, $delivery->courier_id]);
        $this->assertSame(1, array_count_values($this->events($delivery))['delivered']);
    }

    public function test_only_whoever_may_cancel_orders_decides_and_with_the_flag_off_nobody(): void
    {
        $issue = $this->issueOf($this->deliveredAfterReassign());
        foreach ([$this->courier, $this->second, $this->customer] as $stranger) {
            $this->resolve($issue, 'mark_delivered', null, $stranger)->assertStatus(403);
        }
        $this->courierApp(false);
        $this->resolve($issue, 'mark_delivered')->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');
        $this->assertNull($issue->refresh()->resolved_at);
    }
}
