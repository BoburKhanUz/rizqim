<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;
use App\Services\Order\OrderQueryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 7.2): which deliveries a courier reads. Their own, and the food they still hold
 * after a hand-over; anything else does not exist for them.
 */
class CourierDeliveries
{
    public const HISTORY_PAGE = 50;

    public function __construct(private readonly OrderQueryService $cursors) {}

    /**
     * @return Collection<int, Delivery>
     */
    public function active(User $courier): Collection
    {
        return $this->query($courier)->activeFor((int) $courier->id)->with(DeliveryPresenter::RELATIONS)->orderBy('sequence')->orderBy('id')->get();
    }

    /**
     * Final deliveries that ended in [$from, $to), newest first.
     *
     * @param  array{at: string, id: int}|null  $after  cursor()
     * @return array{deliveries: Collection<int, Delivery>, next_cursor: string|null}
     */
    public function history(User $courier, Carbon $from, Carbon $to, ?array $after): array
    {
        $query = $this->query($courier)->where('courier_id', $courier->id)
            ->whereIn('state', [DeliveryState::DELIVERED->value, DeliveryState::CANCELED->value])
            ->where('ended_at', '>=', $from->copy()->utc())->where('ended_at', '<', $to->copy()->utc());
        if ($after !== null) {
            $query->whereRaw('(ended_at, id) < (?, ?)', [$after['at'], $after['id']]);
        }
        $rows = $query->with(DeliveryPresenter::RELATIONS)->orderByDesc('ended_at')->orderByDesc('id')->limit(self::HISTORY_PAGE + 1)->get();
        $page = $rows->take(self::HISTORY_PAGE)->values();
        $last = $page->last();

        return [
            'deliveries' => $page,
            'next_cursor' => $rows->count() > self::HISTORY_PAGE && $last !== null
                ? self::cursorOf((string) $last->getRawOriginal('ended_at'), (int) $last->id)
                : null,
        ];
    }

    protected static function cursorOf(string $at, int $id): string
    {
        return rtrim(strtr(base64_encode((string) json_encode(['t' => $at, 'i' => $id])), '+/', '-_'), '=');
    }

    /**
     * A cursor history() made (the format of the order lists, checked by them); null when the string is not one.
     *
     * @return array{at: string, id: int}|null
     */
    public function cursor(string $cursor): ?array
    {
        $decoded = $this->cursors->decodeCursor($cursor);

        return $decoded !== null ? ['at' => $decoded['created_at'], 'id' => $decoded['id']] : null;
    }

    /**
     * @throws CourierRefusal 404
     */
    public function readable(User $courier, string $uuid): Delivery
    {
        return $this->query($courier)->where('uuid', $uuid)
            ->where(fn (Builder $mine) => $mine->where('courier_id', $courier->id)
                ->orWhere(fn (Builder $holder) => $holder->where('cash_held_by', $courier->id)
                    ->where(fn (Builder $why) => $why->whereIn('state', array_map(fn (DeliveryState $state) => $state->value, DeliveryState::active()))->orWhere('return_pending', true)
                        ->orWhere(fn (Builder $left) => $left->where('state', DeliveryState::DELIVERED->value)->whereNull('returned_at')))))
            ->first() ?? throw CourierRefusal::notFound();
    }

    /**
     * For accept and decline: theirs, or theirs once (whose answer is 409 `not_assigned`).
     *
     * @throws CourierRefusal 404
     */
    public function answerable(User $courier, string $uuid): Delivery
    {
        $delivery = $this->query($courier)->where('uuid', $uuid)->first();

        return $delivery !== null && ($delivery->courier_id === (int) $courier->id || DeliveryWriter::wasTheirs($delivery, $courier))
            ? $delivery
            : throw CourierRefusal::notFound();
    }

    /**
     * @return Builder<Delivery>
     */
    protected function query(User $courier): Builder
    {
        return Delivery::query()->where('store_id', $courier->store_id);
    }
}
