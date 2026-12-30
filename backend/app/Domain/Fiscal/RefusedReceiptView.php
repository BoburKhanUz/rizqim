<?php

namespace App\Domain\Fiscal;

use App\Models\FiscalReceipt;
use App\Models\FiscalReceiptRevision;
use App\Support\Money;

/**
 * What a receipt answer says more with config('fiscal.refused_ways_out') on; nothing with it off. A list loads
 * RELATIONS first.
 */
final class RefusedReceiptView
{
    /** One content the receipt had before; the oldest first, `revision` 0 is what was sent first */
    public const REVISION = 'array{revision: int, lines: list<array<string, mixed>>, vat_total: string, tax_regime: string|null, driver: string, failure_kind: ' . FiscalFailureKind::class . '|null, error: string|null, attempts: int, replaced_by: array{id: int, name: string}|null, replaced_at: string}';

    /** The keys of card() for a documented array shape */
    public const CARD = 'failure_kind?: ' . FiscalFailureKind::class . '|null, may_be_registered?: bool, can_rebuild?: bool, revisions?: list<' . self::REVISION . '>';

    /** The keys of till() for a documented array shape */
    public const TILL = 'failure_kind?: ' . FiscalFailureKind::class . '|null, may_be_registered?: bool';

    public const RELATIONS = ['revisions.replacedBy:id,name'];

    /**
     * The panel's and the admin's: how it failed, whether the provider may hold it, whether it can be sent again with
     * lines put right, and the contents it had before.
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
                'replaced_by' => $kept->replacedBy !== null ? ['id' => (int) $kept->replacedBy->id, 'name' => (string) $kept->replacedBy->name] : null,
                'replaced_at' => $kept->replaced_at->toIso8601String(),
            ])->all()),
        ];
    }

    /**
     * The till's: what to tell the cashier (refused, or no answer), and whether a mark by hand needs a second yes.
     *
     * @return array<string, mixed>
     */
    public static function till(FiscalReceipt $receipt): array
    {
        return RefusedWaysOut::on()
            ? ['failure_kind' => $receipt->failure_kind?->value, 'may_be_registered' => $receipt->mayBeRegistered()]
            : [];
    }
}
