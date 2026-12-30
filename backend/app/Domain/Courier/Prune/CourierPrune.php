<?php

namespace App\Domain\Courier\Prune;

use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Fleet\Models\FleetOp;
use Illuminate\Database\Eloquent\Model;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md section 6 "Saqlash"; config courier.retention): the courier app's journals after
 * their time, and the points a courier stood at (the customer's door) 30 days after the delivery ended: the distances
 * stay. Of every store, with the flag or without: a store that switched the app off keeps no longer than the others.
 */
class CourierPrune
{
    private const CHUNK = 1000;

    /**
     * @return array<string, int> what was removed: table => rows
     */
    public function run(): array
    {
        return [
            'delivery_events' => $this->older(DeliveryEvent::class, 'received_at', 'received_at', 'delivery_events_days'),
            // A decline said again is as old as its last time; the rows were written in the order of the first
            'delivery_declines' => $this->older(DeliveryDecline::class, 'declined_at', 'created_at', 'delivery_declines_days'),
            'courier_ops' => $this->older(CourierOp::class, 'received_at', 'received_at', 'courier_ops_days'),
            'fleet_ops' => $this->older(FleetOp::class, 'received_at', 'received_at', 'courier_ops_days'),
            'telegram_order_messages' => $this->older(TelegramOrderMessage::class, 'created_at', 'created_at', 'telegram_order_messages_days'),
            'coordinates' => $this->coordinates(),
        ];
    }

    /**
     * From the oldest row on, until one is met that was written ($written) after the limit: the ids grow with the time, so
     * the journal needs no index of its own for this.
     *
     * @param  class-string<Model>  $model
     */
    private function older(string $model, string $age, string $written, string $days): int
    {
        $limit = now()->subDays((int) config("courier.retention.{$days}"));
        $removed = 0;
        $after = 0;
        do {
            $rows = $model::query()->toBase()->where('id', '>', $after)->orderBy('id')->limit(self::CHUNK)->get(['id', $written]);
            if ($rows->isNotEmpty()) {
                $removed += $model::query()->whereIn('id', $rows->pluck('id')->all())->where($age, '<', $limit)->toBase()->delete();
            }
            $last = $rows->last();
            $after = (int) ($last->id ?? 0);
        } while ($rows->count() === self::CHUNK && $limit->gt($last->{$written}));

        return $removed;
    }

    private function coordinates(): int
    {
        $limit = now()->subDays((int) config('courier.retention.coordinates_days'));
        $cleared = 0;
        do {
            // The condition of deliveries_coordinates_index
            $ids = Delivery::query()->where('ended_at', '<', $limit)->where(fn ($query) => $query->whereNotNull('done_lat')->orWhereNotNull('arrived_lat'))
                ->orderBy('ended_at')->limit(self::CHUNK)->pluck('id');
            if ($ids->isNotEmpty()) {
                $cleared += Delivery::query()->whereIn('id', $ids->all())->toBase()->update(['arrived_lat' => null, 'arrived_lng' => null, 'done_lat' => null, 'done_lng' => null]);
            }
        } while ($ids->count() === self::CHUNK);

        return $cleared;
    }
}
