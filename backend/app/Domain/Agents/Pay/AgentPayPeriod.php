<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentSettings;
use App\Services\Admin\Today\PlatformStats;
use Carbon\CarbonImmutable;

/**
 * The days one list of payouts is for, by the two pay-days the office has typed: both, and a month is paid in two parts, the first to
 * the 15th; only the one of the month's end, and it is paid whole; without that one nobody is paid. Days of Tashkent, "2027-01-25".
 */
final readonly class AgentPayPeriod
{
    private const MID = 15;

    private function __construct(
        public string $from,
        public string $to,
        /** The day it is to be paid on */
        public string $paysOn,
    ) {}

    /** The period a day is in; null: the pay-days are not typed. */
    public static function of(string $day): ?self
    {
        $end = AgentSettings::payDayEnd();
        if ($end === null) {
            return null;
        }
        $mid = AgentSettings::payDayMid();
        $at = self::day($day);
        $first = $at->startOfMonth();
        $last = $at->endOfMonth();
        if ($mid !== null && $at->day <= self::MID) {
            return new self($first->toDateString(), $first->setDay(self::MID)->toDateString(), $first->setDay($mid)->toDateString());
        }

        return new self(($mid !== null ? $first->setDay(self::MID + 1) : $first)->toDateString(), $last->toDateString(), $first->addMonth()->setDay($end)->toDateString());
    }

    public static function today(): string
    {
        return CarbonImmutable::now(PlatformStats::TIMEZONE)->toDateString();
    }

    /** The one before it, by the pay-days of now. */
    public function previous(): self
    {
        return self::of(self::day($this->from)->subDay()->toDateString()) ?? $this;
    }

    /** Whether its last day is over: a list is made only then. */
    public function isOver(): bool
    {
        return $this->to < self::today();
    }

    private static function day(string $day): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $day, PlatformStats::TIMEZONE) ?: throw new \InvalidArgumentException("No day: {$day}");
    }
}
