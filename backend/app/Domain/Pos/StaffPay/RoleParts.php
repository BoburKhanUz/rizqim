<?php

namespace App\Domain\Pos\StaffPay;

use App\Domain\Staff\StoreWorker;
use App\Models\StaffPayRule;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * One business day of a person as the calculator takes it, in as many entries as there are pay rules that day (the owner's
 * decision of 29.12.2026: each day is paid by the role of that day). Almost always one entry. More of them:
 *
 *  - on the day a role was changed. It changes at a moment, so the day is cut there: sales, service charge, hours and
 *    bookings go to the role they happened in. What is one for the whole day is given once, to a role whose rule pays for
 *    it, so that nothing is lost and nothing is paid twice: the shift, to one that worked that day (of two, the one with
 *    more hours, then more bills, then the later); the day of a guarantee per period; tips and banquets, which have a
 *    date and no time.
 *  - when a bill sold in another role is refunded: the refund is taken off by that role's rule.
 *
 * Roles paid by one rule (the person's own, or a change there and back) are one entry.
 *
 * @phpstan-import-type Day from StaffPayMetrics
 *
 * @phpstan-type Entry array{date: string, rule: array{uuid: string, components: list<array<string, mixed>>}|null, employed: bool, worked: bool, shared: bool, shown: bool, role: string, minutes: int, sales: Money, service_charge: Money, events: array<string, int>, tips: Money}
 */
final class RoleParts
{
    /**
     * @param  Collection<int, StaffPayRule>  $rules
     * @param  Day|null  $metric  the person's whole day; null: nothing happened
     * @param  array<int, Day>  $parts  StaffPayMetrics `parts` of the day
     * @return non-empty-list<Entry>
     */
    public static function ofDay(StoreWorker $worker, Collection $rules, string $date, ?array $metric, array $parts, bool $employed): array
    {
        $stints = $worker->stintsOn($date);
        // No rule for the days they were not on the staff, except what came in then (a bill paid later, a refund)
        if (!$employed && $metric === null) {
            return [self::entry($date, null, false, StaffPayMetrics::emptyDay(), $worker->job((int) array_key_first($stints))['role']->value)];
        }

        $groups = [];
        foreach (array_unique([...array_keys($stints), ...array_diff(array_keys($parts), [StaffPayMetrics::UNPLACED])]) as $job) {
            $rule = StaffPayRules::effective($rules, $worker, $date, $job);
            $key = (string) $rule?->uuid;
            $groups[$key] ??= ['rule' => $rule, 'role' => $worker->job($job)['role']->value, 'here' => false, 'day' => StaffPayMetrics::emptyDay()];
            $groups[$key]['here'] = $groups[$key]['here'] || isset($stints[$job]);
            $groups[$key]['day'] = StaffPayMetrics::sum($groups[$key]['day'], $parts[$job] ?? StaffPayMetrics::emptyDay());
        }
        if (count($groups) === 1) {
            $only = reset($groups);

            return [self::entry($date, $only['rule'], $employed, $metric ?? StaffPayMetrics::emptyDay(), $only['role'])];
        }

        // Only a role of this day has a shift, a day of a guarantee, a tip of it
        $here = array_filter($groups, fn (array $group) => $group['here']);
        $unplaced = $parts[StaffPayMetrics::UNPLACED] ?? null;
        if ($unplaced !== null) {
            $tips = self::whose($here, fn (array $component) => $component['type'] === PayComponentType::TIPS->value);
            $events = self::whose($here, fn (array $component) => $component['type'] === PayComponentType::EVENT_RATE->value);
            $groups[$tips]['day'] = StaffPayMetrics::sum($groups[$tips]['day'], ['events' => []] + $unplaced);
            $groups[$events]['day'] = StaffPayMetrics::sum($groups[$events]['day'], ['events' => $unplaced['events']] + StaffPayMetrics::emptyDay());
        }
        $atWork = array_filter($here, fn (array $group) => $group['day']['minutes'] > 0 || $group['day']['bills'] > 0);
        $shift = $metric !== null && $metric['worked'] ? self::whose($atWork !== [] ? $atWork : $here, fn (array $component) => $component['type'] === PayComponentType::SHIFT_RATE->value
            || ($component['type'] === PayComponentType::GUARANTEE->value && ($component['per'] ?? 'shift') !== GuaranteePer::PERIOD->value)) : null;
        $covered = $employed ? self::whose($here, fn (array $component) => $component['type'] === PayComponentType::GUARANTEE->value && ($component['per'] ?? 'shift') === GuaranteePer::PERIOD->value) : null;

        $entries = [];
        foreach ($groups as $key => $group) {
            $key = (string) $key;
            $entry = self::entry($date, $group['rule'], $key === $covered, ['worked' => $key === $shift] + $group['day'], $group['role']);
            // The sales of a role whose shift that day is another's still earn their percent (a guarantee per shift)
            $entry['shared'] = $group['here'] && $key !== $shift;
            $entry['shown'] = $group['here'] && ($key === $shift || ($key === $covered && ($shift === null || self::paysPeriod($group['rule']))) || $group['day'] != StaffPayMetrics::emptyDay());
            $entries[] = $entry;
        }

        return $entries;
    }

    private static function paysPeriod(?StaffPayRule $rule): bool
    {
        return array_filter($rule->components ?? [], fn (array $component) => $component['type'] === PayComponentType::GUARANTEE->value && ($component['per'] ?? 'shift') === GuaranteePer::PERIOD->value) !== [];
    }

    /**
     * Whose is what the day has one of: of the roles whose rule pays for it (all of them, when none does), the one with
     * the most hours, then bills, then the last.
     *
     * @param  non-empty-array<string, array{rule: StaffPayRule|null, role: string, here: bool, day: Day}>  $groups
     * @param  callable(array<string, mixed>): bool  $pays
     */
    private static function whose(array $groups, callable $pays): string
    {
        $paying = array_filter($groups, fn (array $group) => array_filter($group['rule']->components ?? [], $pays) !== []);
        $whose = '';
        $most = [0, 0];
        foreach ($paying !== [] ? $paying : $groups as $key => $group) {
            $weight = [$group['day']['minutes'], $group['day']['bills']];
            if ($weight >= $most) {
                [$whose, $most] = [(string) $key, $weight];
            }
        }

        return $whose;
    }

    /**
     * @param  Day  $day
     * @return Entry
     */
    private static function entry(string $date, ?StaffPayRule $rule, bool $employed, array $day, string $role): array
    {
        return [
            'date' => $date,
            'rule' => $rule !== null ? ['uuid' => (string) $rule->uuid, 'components' => $rule->components] : null,
            'employed' => $employed,
            'worked' => $day['worked'],
            'shared' => false,
            'shown' => true,
            'role' => $role,
            'minutes' => $day['minutes'],
            'sales' => $day['sales'],
            'service_charge' => $day['service_charge'],
            'events' => $day['events'],
            'tips' => $day['tips'],
        ];
    }
}
