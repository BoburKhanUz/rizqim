<?php

namespace App\Domain\Agents;

/**
 * What the business decides about the field agents: typed by the superadmin in the control centre (SystemSettings, group
 * `agents`), written nowhere in the code. Null: nobody has typed it, and whoever asks does without it: no number in a text, no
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

    private static function number(string $key): ?int
    {
        $value = self::text($key);

        return $value !== null && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function text(string $key): ?string
    {
        $value = trim((string) setting($key));

        return $value !== '' ? $value : null;
    }
}
