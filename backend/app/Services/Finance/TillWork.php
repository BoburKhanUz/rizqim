<?php

namespace App\Services\Finance;

use App\Enums\DeviceType;
use App\Models\CashMovement;
use App\Models\Device;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use Illuminate\Support\Facades\DB;

/**
 * When a terminal first did a till's work: a shift opened on it, a payment or a refund taken on it, cash moved in or out
 * of a drawer from it (`devices.till_since`). The app a terminal runs is only its own word (`devices.app`), and the
 * server lets any terminal do what its signed-in staff may; the waiter app does none of these, so a terminal that says it
 * is a waiter's phone stays free until it does one, and is billed as a till from then on (Device::scopeBillable,
 * docs/BILLING.md). The work itself is never refused.
 */
final class TillWork
{
    public static function listen(): void
    {
        foreach ([PosShift::class, Payment::class, PosRefund::class, CashMovement::class] as $model) {
            $model::created(function (PosShift|Payment|PosRefund|CashMovement $row) {
                $deviceId = $row->getAttribute('device_id');
                if ($deviceId !== null) {
                    self::mark((int) $deviceId);
                }
            });
        }
    }

    /**
     * After the commit, so no money waits for the device's row, and never in the money's way: the next one marks it.
     */
    private static function mark(int $deviceId): void
    {
        $at = now();
        DB::afterCommit(fn () => rescue(fn () => Device::query()->whereKey($deviceId)
            ->where('type', DeviceType::POS->value)
            ->whereNull('till_since')
            ->toBase()->update(['till_since' => $at])));
    }
}
