<?php

namespace App\Domain\Agents\Enums;

/**
 * What decides an agent's pay, each with its versions (agent_pay_terms.key): typed by the superadmin as the setting of the
 * same name (setting()), and counted from a month on, never backwards. No value of any is written in the code.
 */
enum AgentPayKey: string
{
    /** So'm for a place opened, once so many people have ordered there within so many days */
    case OPENING_SUM = 'opening_sum';
    case OPENING_ORDERS = 'opening_orders';
    case OPENING_DAYS = 'opening_days';

    /** Per cent of the commission RIZQIM kept: in the first months of a place, and after them */
    case SHARE_FIRST = 'share_first';
    case SHARE_FIRST_MONTHS = 'share_first_months';
    case SHARE_LATER = 'share_later';

    /** The least a month brings, in an agent's first months, to whoever opened so many places in it */
    case FLOOR_SUM = 'floor_sum';
    case FLOOR_MONTHS = 'floor_months';
    case FLOOR_PLACES = 'floor_places';

    /** The key of App\Services\Admin\System\SystemSettings it is typed as */
    public function setting(): string
    {
        return 'agents_' . $this->value;
    }

    /** Null: a setting that is no term of the pay */
    public static function ofSetting(string $setting): ?self
    {
        return str_starts_with($setting, 'agents_') ? self::tryFrom(substr($setting, strlen('agents_'))) : null;
    }

    /** What is earned by it. A kind is earned only while every key of it has a value */
    public function kind(): AgentEntryKind
    {
        return match ($this) {
            self::OPENING_SUM, self::OPENING_ORDERS, self::OPENING_DAYS => AgentEntryKind::OPENING,
            self::SHARE_FIRST, self::SHARE_FIRST_MONTHS, self::SHARE_LATER => AgentEntryKind::SHARE,
            self::FLOOR_SUM, self::FLOOR_MONTHS, self::FLOOR_PLACES => AgentEntryKind::FLOOR,
        };
    }

    /**
     * @return list<self>
     */
    public static function of(AgentEntryKind $kind): array
    {
        return array_values(array_filter(self::cases(), fn (self $key) => $key->kind() === $kind));
    }
}
