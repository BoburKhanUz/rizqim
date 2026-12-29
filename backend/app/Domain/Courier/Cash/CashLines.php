<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\Delivery;
use Illuminate\Support\Collection;

/**
 * Phase 7, K2-FM2 (docs/PHASE7_K2_PLAN.md, the last section): the lines of one delivery on every courier's account, read once, and which of
 * them hold. The journal is only added to: a line that turned out wrong is taken back by another (`reverses_id`), and that one may be taken
 * back in turn. So a line holds while the number of those after it is even. Read with the delivery's row locked: nobody adds to them then.
 */
final class CashLines
{
    /** @var array<int, CourierCashEntry> by the id of the line it takes back */
    private array $takenBackBy = [];

    /** @param  Collection<int, CourierCashEntry>  $lines  in the order they were written */
    private function __construct(private Collection $lines)
    {
        foreach ($lines as $line) {
            $this->know($line);
        }
    }

    public static function of(Delivery $delivery): self
    {
        return new self(CourierCashEntry::query()->where('delivery_id', $delivery->id)->orderBy('id')->get());
    }

    public function add(CourierCashEntry $line): void
    {
        $this->lines->push($line);
        $this->know($line);
    }

    /**
     * The lines of these types that hold.
     *
     * @param  list<CashEntryType>  $types
     * @return Collection<int, CourierCashEntry>
     */
    public function holding(array $types, ?int $courierId = null): Collection
    {
        return $this->written($types, $courierId)->filter($this->holds(...))->values();
    }

    /**
     * The lines of these types, whether they hold or not; never one that takes another back.
     *
     * @param  list<CashEntryType>  $types
     * @return Collection<int, CourierCashEntry>
     */
    public function written(array $types, ?int $courierId = null): Collection
    {
        return $this->lines->filter(fn (CourierCashEntry $line) => $line->reverses_id === null && in_array($line->type, $types, true) && ($courierId === null || $line->courier_id === $courierId))->values();
    }

    public function holds(CourierCashEntry $line): bool
    {
        for ($holds = true; isset($this->takenBackBy[$line->id]); $holds = !$holds) {
            $line = $this->takenBackBy[$line->id];
        }

        return $holds;
    }

    /** The last word about $line: to take it back, or to put it back, is to take this one back. */
    public function lastOf(CourierCashEntry $line): CourierCashEntry
    {
        while (isset($this->takenBackBy[$line->id])) {
            $line = $this->takenBackBy[$line->id];
        }

        return $line;
    }

    /** The loss of food $food, whoever is charged for it. */
    public function loss(int $food): ?CourierCashEntry
    {
        return $this->written([CashEntryType::GOODS_LOST])->first(fn (CourierCashEntry $line) => $line->food_no === $food);
    }

    /** The one charge by hand an order may have. */
    public function charge(): ?CourierCashEntry
    {
        return $this->written([CashEntryType::ADJUSTMENT])->first();
    }

    /** @return list<int> the couriers who have a line */
    public function couriers(): array
    {
        return array_values($this->lines->map(fn (CourierCashEntry $line) => $line->courier_id)->unique()->all());
    }

    private function know(CourierCashEntry $line): void
    {
        if ($line->reverses_id !== null) {
            $this->takenBackBy[$line->reverses_id] = $line;
        }
    }
}
