<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Pay\Models\AgentEntry;
use Illuminate\Support\Collection;

/**
 * A line of an agent's pay as the office sees it, in a list and in the agent's month. What `facts` holds is said here: of an opening
 * {orders: ids, customers: ids, marks: AdminAgentShapes::MARKS}, of a share {kept: the commission it is a part of}, of a floor
 * {opened, without_orders}. Nothing of it is for the agent.
 */
final class AgentEntryPresenter
{
    /** Load with the entries */
    public const WITH = ['place:id,uuid,name', 'author:id,name', 'payout:id,list_id'];

    /**
     * @param  Collection<int, AgentEntry>  $entries
     * @return list<array<string, mixed>>
     *
     * @see AdminAgentShapes::ENTRY
     */
    public static function entries(Collection $entries): array
    {
        $now = self::countedNow($entries);

        return array_values($entries->map(fn (AgentEntry $entry) => self::entry($entry, $now[$entry->id] ?? null))->all());
    }

    /**
     * How many of the people an opening was paid for still have the order they were counted by. As the login role.
     *
     * @param  Collection<int, AgentEntry>  $entries
     * @return array<int, int> by the entry, only of openings that stand
     */
    public static function countedNow(Collection $entries): array
    {
        $openings = $entries->filter(fn (AgentEntry $entry) => $entry->kind === AgentEntryKind::OPENING && isset($entry->facts['marks']['counted']))->keyBy('id');
        $back = OpeningPeople::givenBack(array_values($openings->flatMap(fn (AgentEntry $entry) => $entry->facts['orders'] ?? [])->all()));

        return $openings->map(fn (AgentEntry $entry) => (int) $entry->facts['marks']['counted'] - count(array_intersect($entry->facts['orders'] ?? [], $back)))->all();
    }

    /**
     * @return array<string, mixed>
     *
     * @see AdminAgentShapes::ENTRY
     */
    public static function entry(AgentEntry $entry, ?int $countedNow = null): array
    {
        $facts = $entry->facts ?? [];

        return [
            'id' => $entry->id,
            'kind' => $entry->kind->value,
            'kind_label' => $entry->kind->label(),
            'amount' => $entry->amount,
            'earned_on' => $entry->earned_on,
            'month' => substr($entry->counts_to, 0, 7),
            'place' => $entry->place !== null ? ['uuid' => $entry->place->uuid, 'name' => $entry->place->name] : null,
            'reason' => $entry->reason,
            'by' => $entry->author !== null ? ['id' => (int) $entry->author->id, 'name' => (string) $entry->author->name] : null,
            'marks' => $entry->kind === AgentEntryKind::OPENING ? ($facts['marks'] ?? null) : null,
            'counted_now' => $countedNow,
            'floor' => $entry->kind === AgentEntryKind::FLOOR && isset($facts['opened']) ? ['opened' => $facts['opened'], 'without_orders' => $facts['without_orders']] : null,
            'list_id' => $entry->payout?->list_id,
            'created_at' => $entry->created_at->toIso8601String(),
        ];
    }
}
