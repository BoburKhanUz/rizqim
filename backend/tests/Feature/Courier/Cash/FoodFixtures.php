<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Phase 7, K2-FM2: food that is lost, given on, cooked again and decided about, through the couriers' phones and the staff's routes.
 */
trait FoodFixtures
{
    use CashFixtures;

    /** Could not be handed over, and never came back (or did: 'received'). */
    protected function lose(array $phone, Delivery $delivery, string $result = 'lost'): void
    {
        $this->applied($phone, 'arrived', $delivery);
        $this->travel(601)->seconds();
        $this->applied($phone, 'failed', $delivery, ['reason' => 'absent']);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => $result, 'note' => 'Yiqilib tushgan'])->assertOk();
    }

    protected function giveTo(User $courier, Delivery $delivery): void
    {
        $this->travel(2)->seconds();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $courier->id])->assertOk();
    }

    protected function due(array $phone, Delivery $delivery): string
    {
        return (string) $this->api($phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.payment.due_at_pickup');
    }

    /** The pickup, paid for first where the limit asks for it. */
    protected function take(array $phone, Delivery $delivery): void
    {
        if (($due = $this->due($phone, $delivery)) !== '0.00') {
            $this->receive($phone['user'], $due)->assertOk();
        }
        $this->applied($phone, 'picked_up', $delivery);
    }

    /** Decides the open issue of the delivery ($courier's, or the first about a `delivered`). */
    protected function decide(Delivery $delivery, string $decision, ?User $courier = null): TestResponse
    {
        return $this->dispatch($this->manager, 'POST', "issues/{$this->issueOf($delivery, $courier)->uuid}/resolve", ['decision' => $decision]);
    }

    /** @return list<string> what the staff are offered about it */
    protected function offered(Delivery $delivery, ?User $courier = null): array
    {
        $uuid = $this->issueOf($delivery, $courier)->uuid;

        return collect($this->dispatch($this->manager, 'GET', 'issues')->assertOk()->json('data.issues'))->firstWhere('uuid', $uuid)['decisions'];
    }

    protected function issueOf(Delivery $delivery, ?User $courier = null): CourierSyncIssue
    {
        $open = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->open()->orderBy('id')->get()->filter(fn (CourierSyncIssue $issue) => $courier === null || $issue->courier_id === $courier->id);

        return $open->first(fn (CourierSyncIssue $issue) => $issue->type === CourierOpType::DELIVERED) ?? $open->first() ?? $this->fail('No open issue');
    }
}
