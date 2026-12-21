<?php

namespace App\Enums;

/**
 * T4 step 15 (T4 design 5): in how many different stores a customer has ordered — the buckets of the admin's
 * "stores per customer" table.
 */
enum StoresCountBucket: string
{
    case One = '1';
    case Two = '2';
    case ThreePlus = '3+';

    /** SQL CASE over an integer column giving the bucket's value (the column name is ours, never a request's) */
    public static function sql(string $column): string
    {
        return "CASE WHEN {$column} <= 1 THEN '1' WHEN {$column} = 2 THEN '2' ELSE '3+' END";
    }
}
