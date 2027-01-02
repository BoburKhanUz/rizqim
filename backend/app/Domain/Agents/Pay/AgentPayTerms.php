<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPayKey;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use App\Services\Admin\Today\PlatformStats;
use Carbon\CarbonImmutable;

/**
 * The versions of what decides the pay (agent_pay_terms): written when the superadmin saves the settings, read by the month they count
 * for. Nothing of the pay is worked out from the settings themselves.
 */
final class AgentPayTerms
{
    /** "From the beginning": before any contract */
    private const BEGINNING = '2000-01-01';

    /** @param array<string, list<array{from: string, value: string|null}>> $versions AgentPayKey value => its versions, the latest first */
    private function __construct(private readonly array $versions) {}

    public static function load(): self
    {
        return new self(Agents::rows(fn () => AgentPayTerm::query()->orderByDesc('id')->get())->groupBy(fn (AgentPayTerm $term) => $term->key->value)
            ->map(fn ($terms) => $terms->map(fn (AgentPayTerm $term) => ['from' => $term->from_month, 'value' => $term->value])->values()->all())->all());
    }

    /**
     * The superadmin has saved settings: a version of each AgentPayKey among them, in the transaction that saves them. From the 1st of
     * the next month; from the beginning while nothing of that kind was ever earned.
     *
     * @param  array<string, string|null>  $after  setting => value, null: taken away
     */
    public static function changed(array $after, ?int $userId): void
    {
        $terms = array_filter(array_map(AgentPayKey::ofSetting(...), array_combine(array_keys($after), array_keys($after))));
        if ($terms === []) {
            return;
        }
        // No run may earn the first of a kind between the question and the answer
        AgentPayRun::lock();
        $earned = [];
        foreach ($terms as $setting => $key) {
            $kind = $key->kind();
            $earned[$kind->value] ??= AgentEntry::query()->where('kind', $kind)->exists();
            AgentPayTerm::query()->create(['key' => $key, 'value' => $after[$setting], 'from_month' => $earned[$kind->value] ? self::nextMonth() : self::BEGINNING, 'created_by' => $userId]);
        }
    }

    /** @param string $month any day of it */
    public function value(AgentPayKey $key, string $month): ?string
    {
        $month = substr($month, 0, 8) . '01';
        foreach ($this->versions[$key->value] ?? [] as $version) {
            if ($version['from'] <= $month) {
                return $version['value'];
            }
        }

        return null;
    }

    /**
     * The three values of a kind in a month, in the order of AgentPayKey; null: one of them is not set, so nothing of it is earned.
     *
     * @param  string  $month  any day of it
     * @return array{string, string, string}|null
     */
    public function of(AgentEntryKind $kind, string $month): ?array
    {
        $values = array_map(fn (AgentPayKey $key) => $this->value($key, $month), AgentPayKey::of($kind));

        return count($values) === 3 && !in_array(null, $values, true) ? $values : null;
    }

    /**
     * Of a setting whose newest value does not count yet: the day it does, and what counts until then. Null: it counts.
     *
     * @return array{from: string, now: string|null}|null
     */
    public function waits(AgentPayKey $key): ?array
    {
        $newest = $this->versions[$key->value][0] ?? null;

        return $newest !== null && $newest['from'] > AgentPayPeriod::today() ? ['from' => $newest['from'], 'now' => $this->value($key, AgentPayPeriod::today())] : null;
    }

    private static function nextMonth(): string
    {
        return CarbonImmutable::now(PlatformStats::TIMEZONE)->startOfMonth()->addMonth()->toDateString();
    }
}
