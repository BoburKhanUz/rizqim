<?php

namespace App\Domain\Fiscal;

use App\Models\FiscalManualMark;
use App\Models\FiscalReceipt;
use App\Models\FiscalReceiptRevision;
use App\Models\User;
use App\Support\Money;

/**
 * What a receipt answer says more with config('fiscal.refused_ways_out') on; nothing with it off. A list loads
 * RELATIONS first.
 */
final class RefusedReceiptView
{
    /**
     * One content the receipt had before; the oldest first, `revision` 0 is what was sent first. `replaced_by` null with
     * `by_rizqim`: one of the RIZQIM team
     */
    public const REVISION = 'array{revision: int, lines: list<array<string, mixed>>, vat_total: string, tax_regime: string|null, driver: string, failure_kind: ' . FiscalFailureKind::class . '|null, error: string|null, attempts: int, replaced_by: array{id: int, name: string}|null, by_rizqim: bool, replaced_at: string}';

    /** The receipt of another device that was written down for this one; its photo is a request of its own */
    public const MARK = 'array{terminal: string, number: string, issued_at: string, sign: string|null, reason: string, has_photo: bool, may_be_registered: bool, marked_by: array{id: int, name: string}|null, approved_by: array{id: int, name: string}|null, by_rizqim: bool, created_at: string}';

    /** The keys of card() for a documented array shape */
    public const CARD = 'failure_kind?: ' . FiscalFailureKind::class . '|null, may_be_registered?: bool, can_rebuild?: bool, revisions?: list<' . self::REVISION . '>, manual_mark?: ' . self::MARK . '|null';

    /** The keys of till() for a documented array shape */
    public const TILL = 'failure_kind?: ' . FiscalFailureKind::class . '|null, may_be_registered?: bool, provider?: string|null';

    public const RELATIONS = ['revisions.replacedBy:id,name,role,platform_role,platform_roles', 'manualMark.markedBy:id,name', 'manualMark.approvedBy:id,name'];

    /**
     * The panel's and the admin's: how it failed, whether the provider may hold it, whether it can be sent again with
     * lines put right, the contents it had before, and the mark by hand.
     *
     * @return array<string, mixed>
     */
    public static function card(FiscalReceipt $receipt): array
    {
        if (!RefusedWaysOut::on()) {
            return [];
        }
        $receipt->loadMissing(self::RELATIONS);

        return self::till($receipt) + [
            'can_rebuild' => app(FiscalService::class)->canRebuild($receipt),
            'revisions' => array_values($receipt->revisions->map(fn (FiscalReceiptRevision $kept) => [
                'revision' => (int) $kept->revision,
                'lines' => $kept->lines,
                'vat_total' => Money::of($kept->vat_total)->toString(),
                'tax_regime' => $kept->tax_regime,
                'driver' => $kept->driver,
                'failure_kind' => $kept->failure_kind?->value,
                'error' => $kept->error,
                'attempts' => (int) $kept->attempts,
                // Which of the RIZQIM team it was is in the admin's audit log, as for a mark
                'replaced_by' => $kept->replacedBy === null || $kept->replacedBy->isPlatformAccount() ? null
                    : ['id' => (int) $kept->replacedBy->id, 'name' => (string) $kept->replacedBy->name],
                'by_rizqim' => $kept->replacedBy?->isPlatformAccount() === true,
                'replaced_at' => $kept->replaced_at->toIso8601String(),
            ])->all()),
            'manual_mark' => $receipt->manualMark !== null ? self::mark($receipt->manualMark) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function mark(FiscalManualMark $mark): array
    {
        $person = fn (?User $user) => $user !== null ? ['id' => (int) $user->id, 'name' => (string) $user->name] : null;

        return [
            'terminal' => $mark->terminal,
            'number' => $mark->number,
            'issued_at' => $mark->issued_at->toIso8601String(),
            'sign' => $mark->sign,
            'reason' => $mark->reason,
            'has_photo' => $mark->photo_path !== null,
            'may_be_registered' => $mark->may_be_registered,
            'marked_by' => $person($mark->markedBy),
            'approved_by' => $person($mark->approvedBy),
            // Which of the RIZQIM team it was is in the admin's audit log
            'by_rizqim' => $mark->admin_id !== null,
            'created_at' => $mark->created_at->toIso8601String(),
        ];
    }

    /**
     * The till's: what to tell the cashier (refused, or no answer), whether a mark by hand needs a second yes, and who
     * registered it (`manual`: marked by hand).
     *
     * @return array<string, mixed>
     */
    public static function till(FiscalReceipt $receipt): array
    {
        return RefusedWaysOut::on()
            ? ['failure_kind' => $receipt->failure_kind?->value, 'may_be_registered' => $receipt->mayBeRegistered(), 'provider' => $receipt->provider]
            : [];
    }
}
