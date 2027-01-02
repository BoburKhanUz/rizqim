<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPayKey;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use App\Enums\OrderStatus;
use App\Enums\StoreApplicationStage;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Store;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Open places and their orders, booked and given back by the real ledger (LedgerService). With AgentFixtures and AgentPayFixtures. Moments
 * are of Tashkent, "2027-02-14 12:00"; every number is made up.
 */
trait AgentPayOrders
{
    private function at(string $tashkent): \Carbon\CarbonImmutable
    {
        return \Carbon\CarbonImmutable::parse($tashkent, 'Asia/Tashkent')->utc();
    }

    /** What the superadmin typed, from the beginning: opening 7777 for 3 people in 40 days, a share of 30 % for two months and 20 % after, a floor of 90000 for 3 months and 2 places. */
    protected function typeTerms(array $with = []): void
    {
        foreach ([
            'opening_sum' => '7777', 'opening_orders' => '3', 'opening_days' => '40', 'share_first' => '30', 'share_first_months' => '2', 'share_later' => '20',
            'floor_sum' => '90000', 'floor_months' => '3', 'floor_places' => '2', ...$with,
        ] as $key => $value) {
            AgentPayTerm::query()->create(['key' => AgentPayKey::from($key), 'value' => $value, 'from_month' => '2000-01-01']);
        }
    }

    /** A place its agent opened at this moment; $with: of the place. `by_hand`: the office did, there is no event. */
    protected function openedPlace(Agent $agent, string $at, array $with = [], bool $byHand = false): AgentPlace
    {
        static $n = 0;
        $n++;
        $store = Store::query()->create(['name' => "Sinov oshxonasi {$n}", 'slug' => "agent-pay-{$n}-" . Str::random(5), 'status' => StoreStatus::ACTIVE, 'credit_limit' => '-90000000', 'phone' => '+99871' . str_pad((string) $n, 7, '0', STR_PAD_LEFT)]);
        $application = $this->makeApplication(StoreApplicationStage::ACTIVE);
        $application->forceFill(['store_id' => $store->id, 'activated_at' => $this->at($at)])->save();
        $place = $this->makePlace($agent, ['name' => $store->name, 'application_id' => $application->id, 'consent_at' => $this->at($at)->subDay(), 'owner_phone' => '+99894' . str_pad((string) (5_000_000 + $n), 7, '0', STR_PAD_LEFT), ...$with]);
        if (!$byHand) {
            $place->record(AgentPlaceEventKind::OPENED, $agent->user)->forceFill(['created_at' => $this->at($at)])->saveQuietly();
        }

        return $place->refresh();
    }

    protected function storeOf(AgentPlace $place): Store
    {
        return Store::query()->findOrFail($place->application()->value('store_id'));
    }

    protected function customer(array $with = []): User
    {
        static $n = 0;
        $n++;
        $user = new User();
        $user->forceFill(['name' => "Mijoz {$n}", 'role' => UserRole::CUSTOMER, 'phone' => '+99897' . str_pad((string) $n, 7, '0', STR_PAD_LEFT), 'telegram_id' => (string) (8_000_000_000 + $n), ...$with])->save();

        return $user;
    }

    /** An order of the Mini App, delivered and booked at this moment: the clock stays there. A commission of 0 books nothing. */
    protected function delivered(AgentPlace $place, string $at, string $commission = '1000', array $with = [], ?User $by = null): Order
    {
        $order = $this->placed($place, $at, $commission, $with, $by);
        $this->deliver($order);

        return $order->refresh();
    }

    protected function placed(AgentPlace $place, string $at, string $commission = '1000', array $with = [], ?User $by = null): Order
    {
        $this->travelTo($this->at($at));

        return Order::query()->create([
            'store_id' => $this->storeOf($place)->id, 'user_id' => ($by ?? $this->customer())->id, 'status' => OrderStatus::ON_THE_WAY, 'order_type' => 'delivery', 'payment_method' => 'cash',
            'payment_owner' => 'STORE', 'channel' => 'telegram', 'total_price' => '100000', 'subtotal' => '100000', 'commission_amount' => $commission, ...$with,
        ]);
    }

    /** Now. */
    protected function deliver(Order $order, bool $booked = true): void
    {
        $order->forceFill(['status' => OrderStatus::DELIVERED])->saveQuietly();
        DB::table('order_status_histories')->insert(['order_id' => $order->id, 'status' => OrderStatus::DELIVERED->value, 'created_at' => now(), 'updated_at' => now()]);
        if ($booked) {
            app(LedgerService::class)->processOrderDelivered($order);
        }
    }

    /** A part of 100000 is given back; $soFar: with the parts before it. */
    protected function refundPart(Order $order, string $part, string $soFar): void
    {
        $request = OrderRefundRequest::query()->create(['order_id' => $order->id, 'store_id' => $order->store_id, 'amount' => $part, 'status' => OrderRefundRequest::APPROVED, 'reason' => 'Sinov', 'decided_at' => now()]);
        app(LedgerService::class)->reverseDeliveredOrderShare($order, (int) $request->id, Money::of($soFar), Money::of('100000'));
    }

    protected function refundWhole(Order $order): void
    {
        app(LedgerService::class)->reverseDeliveredOrder($order);
        $order->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
    }

    protected function move(AgentPlace $place, Agent $to, string $at): void
    {
        $this->travelTo($this->at($at));
        $place->refresh()->record(AgentPlaceEventKind::MOVED, $this->office, ['from_agent_id' => $place->agent_id, 'to_agent_id' => $to->id]);
        $place->update(['agent_id' => $to->id]);
    }

    protected function runAll(): int
    {
        return app(AgentPayRun::class)->all();
    }

    /** @return list<string> "agent amount earned_on month" of each line, in the order they were written; agents by name */
    protected function lines(AgentEntryKind $kind = AgentEntryKind::SHARE): array
    {
        return AgentEntry::query()->with('agent.user')->where('kind', $kind)->orderBy('id')->get()
            ->map(fn (AgentEntry $entry) => "{$entry->agent->user->name} " . (int) $entry->amount . " {$entry->earned_on} " . substr($entry->counts_to, 0, 7))->all();
    }
}
