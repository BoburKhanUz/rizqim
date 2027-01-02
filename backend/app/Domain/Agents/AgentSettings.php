<?php

namespace App\Domain\Agents;

use App\Support\Money;

/**
 * What the business decides about the field agents: typed by the superadmin in the control centre (SystemSettings, group
 * `agents`), written nowhere in the code. What the pay itself is worked out by has versions and is read from
 * App\Domain\Agents\Pay\AgentPayTerms, never from here. Null: nobody has typed it, and whoever asks does without it: no number in a text, no
 * limit, no end of a reservation.
 */
final class AgentSettings
{
    /** How long a place is the agent's after the owner has agreed */
    public static function reserveDays(): ?int
    {
        return self::number('agents_reserve_days');
    }

    /** How many dishes a place needs to be sent to the office */
    public static function minDishes(): ?int
    {
        return self::number('agents_min_dishes');
    }

    /** From what distance the office is shown that the agent stood far from the point. Never told to an agent */
    public static function pointRadius(): ?int
    {
        return self::number('agents_point_radius_m');
    }

    /** What an agent is told about their pay */
    public static function payText(): ?string
    {
        return self::text('agents_pay_text');
    }

    /** How an agent reaches the office: a phone or a Telegram name */
    public static function officeContact(): ?string
    {
        return self::text('agents_office_contact');
    }

    /** Income tax withheld from an agent with a civil-law contract, per cent. Zero is a value; null: no list with one of them is made */
    public static function taxPercent(): ?string
    {
        return self::percent('agents_tax_percent');
    }

    /** Social tax on top of what such an agent earned, per cent. As taxPercent() */
    public static function socialPercent(): ?string
    {
        return self::percent('agents_social_percent');
    }

    /** The day of the month on which its first half is paid. Null: a month is paid once */
    public static function payDayMid(): ?int
    {
        return self::number('agents_payday_mid');
    }

    /** The day of the next month on which the end of a month is paid. Null: nobody is paid */
    public static function payDayEnd(): ?int
    {
        return self::number('agents_payday_end');
    }

    /** Within how many days an agent is told that their dispute is answered */
    public static function disputeDays(): ?int
    {
        return self::number('agents_dispute_days');
    }

    private static function number(string $key): ?int
    {
        $value = self::text($key);

        return $value !== null && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** @return numeric-string|null with two decimals, as it is kept on a payout */
    private static function percent(string $key): ?string
    {
        $value = self::text($key);

        return $value !== null && is_numeric($value) && (float) $value >= 0 ? Money::of($value)->toString() : null;
    }

    private static function text(string $key): ?string
    {
        $value = trim((string) setting($key));

        return $value !== '' ? $value : null;
    }
}
