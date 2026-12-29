<?php

namespace App\Domain\Pos\Shifts;

use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;

/**
 * Wave L (finding 9): the cash a shift opened with against what was counted at the last close of the same drawer (the
 * till's previous closed shift in the branch). Only told, never a reason to refuse: the drawer's expected cash starts
 * from the opening cash.
 */
final class OpeningCheck
{
    /** `difference`: the opening cash less the count of the last close. Null: nothing to compare with. */
    public const SHAPE = 'array{previous_close: string, difference: string, reason: string|null, note: string|null}|null';

    /** The last close of the terminal's drawer, for the till's opening form. */
    public const LAST_CLOSE = 'array{shift_uuid: string, z_number: int|null, counted_cash: string, closed_at: string|null, closed_by: array{id: int, name: string}|null}|null';

    /** The last closed shift of the drawer, if any. */
    public static function lastClosed(int $deviceId, int $branchId): ?PosShift
    {
        return PosShift::where('device_id', $deviceId)->where('branch_id', $branchId)
            ->where('status', ShiftStatus::CLOSED->value)->whereNotNull('counted_cash')
            ->orderByDesc('closed_at')->orderByDesc('id')->first();
    }

    /**
     * @return array{shift_uuid: string, z_number: int|null, counted_cash: string, closed_at: string|null, closed_by: array{id: int, name: string}|null}|null
     */
    public static function lastClose(int $deviceId, int $branchId): ?array
    {
        $shift = self::lastClosed($deviceId, $branchId);
        $closer = $shift?->closed_by !== null ? User::find($shift->closed_by) : null;

        return $shift === null ? null : [
            'shift_uuid' => (string) $shift->uuid,
            'z_number' => $shift->z_number !== null ? (int) $shift->z_number : null,
            'counted_cash' => Money::of($shift->counted_cash)->toString(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'closed_by' => $closer !== null ? ['id' => (int) $closer->id, 'name' => (string) $closer->name] : null,
        ];
    }

    /**
     * The columns of the opening sum. The reason and the note explain a difference: with none they are not kept.
     *
     * @return array{opening_cash: string, opening_reason: string|null, opening_note: string|null}
     */
    public static function columns(Money $opening, ?string $previous, ?OpeningReason $reason, ?string $note): array
    {
        $differs = $previous !== null && !$opening->minus(Money::of($previous))->isZero();

        return [
            'opening_cash' => $opening->toString(),
            'opening_reason' => $differs ? $reason?->value : null,
            'opening_note' => $differs && filled($note) ? $note : null,
        ];
    }

    /**
     * @return array{previous_close: string, difference: string, reason: string|null, note: string|null}|null
     */
    public static function of(PosShift $shift): ?array
    {
        if ($shift->previous_counted_cash === null) {
            return null;
        }
        $previous = Money::of($shift->previous_counted_cash);

        return [
            'previous_close' => $previous->toString(),
            'difference' => Money::of($shift->opening_cash)->minus($previous)->toString(),
            'reason' => $shift->opening_reason,
            'note' => $shift->opening_note,
        ];
    }

    /** Whether the opening sum differed from the last count. */
    public static function differs(mixed $check): bool
    {
        return is_array($check) && is_numeric($check['difference'] ?? null) && !Money::of((string) $check['difference'])->isZero();
    }

    /** "-50 000 so'm", "+60 000 so'm". */
    public static function difference(mixed $check): string
    {
        $difference = Money::of(is_array($check) && is_numeric($check['difference'] ?? null) ? (string) $check['difference'] : '0');

        return ($difference->isNegative() ? '-' : '+') . number_format($difference->abs()->toFloat(), 0, '.', ' ') . " so'm";
    }

    /** Why, as the owner reads it: the reason with the cashier's note. */
    public static function why(mixed $check): string
    {
        $reason = OpeningReason::read(is_array($check) && is_string($check['reason'] ?? null) ? $check['reason'] : null);
        $note = is_array($check) && is_string($check['note'] ?? null) ? trim($check['note']) : '';

        return ($reason?->label() ?? "sababi ko'rsatilmagan") . ($note !== '' ? " ({$note})" : '');
    }
}
