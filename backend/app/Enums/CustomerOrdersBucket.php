<?php

namespace App\Enums;

/**
 * T4 steps 14-15 (T4 design 5): how many delivered orders a customer has — the buckets of the customer histogram,
 * the same for the store's and the platform's report. The case values are the labels the screens show.
 */
enum CustomerOrdersBucket: string
{
    case One = '1';
    case Two = '2';
    case ThreeToFour = '3-4';
    case FiveToNine = '5-9';
    case TenPlus = '10+';

    public static function of(int $orders): self
    {
        return match (true) {
            $orders <= 1 => self::One,
            $orders === 2 => self::Two,
            $orders <= 4 => self::ThreeToFour,
            $orders <= 9 => self::FiveToNine,
            default => self::TenPlus,
        };
    }

    /** SQL CASE over an integer column giving the bucket's value (the column name is ours, never a request's) */
    public static function sql(string $column): string
    {
        return "CASE WHEN {$column} <= 1 THEN '1' WHEN {$column} = 2 THEN '2' WHEN {$column} <= 4 THEN '3-4' WHEN {$column} <= 9 THEN '5-9' ELSE '10+' END";
    }
}
