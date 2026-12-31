<?php

namespace App\Services\Catalog;

use App\Domain\Pos\Ingredients\IngredientStops;
use App\Enums\StopListSubject;
use App\Models\StopListEntry;
use App\Models\StopListPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps when a dish was off sale (stop_list_history): the stop-list itself forgets an entry the moment it is removed. One
 * row per time a subject was stopped on a branch, opened when the entry is made and ended when it goes; a new reason is no
 * new time, a new `until` moves the row's. Called by the events of StopListEntry, and by StopListService::expire, which
 * deletes many at once. (A deleted branch takes its rows with it: BranchService::delete.)
 *
 * It must never stand in the way of the stop-list: nothing here throws, a row that cannot be written is reported, and the
 * savepoint keeps the caller's transaction usable.
 */
final class StopListHistory
{
    public const KEEP_DAYS = 400;

    public static function started(StopListEntry $entry): void
    {
        self::safely(fn () => self::open($entry, now()));
    }

    /** An entry stopped again after its `until` had passed (nobody had removed it yet) is a new time. */
    public static function changed(StopListEntry $entry): void
    {
        if (!$entry->wasChanged('until')) {
            return;
        }
        $was = $entry->getPrevious()['until'] ?? null;
        self::safely(function () use ($entry, $was) {
            $over = $was !== null && Carbon::parse($was)->isPast();
            if ($over) {
                self::end([(int) $entry->id]);
            }
            if ($over || StopListPeriod::query()->where('entry_id', $entry->id)->whereNull('ended_at')->update(['until' => $entry->until]) === 0) {
                self::open($entry, $over ? now() : $entry->created_at ?? now());
            }
        });
    }

    /**
     * @param  list<int>  $entryIds
     */
    public static function ended(array $entryIds): void
    {
        self::safely(fn () => self::end($entryIds));
    }

    /** The dishes linked to an ingredient changed while it may be stopped somewhere: they are closed (or not) from now on. */
    public static function linksChanged(int $ingredientId): void
    {
        self::safely(fn () => StopListPeriod::query()->where('subject_type', StopListSubject::INGREDIENT->value)->where('subject_id', $ingredientId)
            ->whereNull('ended_at')->update(['product_ids' => json_encode(IngredientStops::closedProductIds($ingredientId))]));
    }

    private static function open(StopListEntry $entry, \DateTimeInterface $at): void
    {
        StopListPeriod::query()->create([
            'store_id' => $entry->store_id,
            'branch_id' => $entry->branch_id,
            'entry_id' => $entry->id,
            'subject_type' => $entry->subject_type,
            'subject_id' => $entry->subject_id,
            'product_ids' => $entry->subject_type === StopListSubject::INGREDIENT ? IngredientStops::closedProductIds((int) $entry->subject_id) : null,
            'started_at' => $at,
            'until' => $entry->until,
        ]);
    }

    /**
     * An entry that goes after its `until` ended then, not when it was swept.
     *
     * @param  list<int>  $entryIds
     */
    private static function end(array $entryIds): void
    {
        StopListPeriod::query()->whereIn('entry_id', $entryIds)->whereNull('ended_at')
            ->update(['ended_at' => DB::raw("least(until, '" . now()->utc()->format('Y-m-d H:i:s') . "'::timestamp)")]);
    }

    private static function safely(\Closure $write): void
    {
        rescue(fn () => DB::transaction($write));
    }
}
