<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Domain\Fiscal\FiscalLine;
use App\Domain\Pos\Billing\ReceiptRebuild;
use App\Enums\Permission;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What "Tuzatib qayta yuborish" would send for a refused receipt (config('fiscal.refused_ways_out')).
 */
#[Group('Owner: fiscal')]
class FiscalRebuildPreviewController extends ManagementController
{
    use FindsFiscalReceipt;

    /** A line of today's data: `product_id` opens the product to put its MXIK right (null: a service charge, a fee) */
    public const NEW_LINE = 'array{product_id: int|null, name: string, mxik_code: string, package_code: string|null, unit: string, quantity: string, unit_price: string, amount: string, vat_rate: string, vat_amount: string, no_vat: bool, commissioner_tin: string|null, marking_code: string|null}';

    public const PREVIEW = 'array{receipt: ' . FiscalReceiptController::RECEIPT . ', can_rebuild: bool, blocked_reason: string|null, blocked_message: string|null, tax_regime: array{stored: string|null, current: string|null}, total: string, vat_total: array{old: string, new: string|null}, current_regime_vat_total: string|null, old_lines: list<' . FiscalReceiptController::LINE . '>, new_lines: list<' . self::NEW_LINE . '>|null}';

    /**
     * A refused receipt with its fiscal data put right (preview)
     *
     * settings.manage. The receipt's lines as stored and as a retry would send them today: a bill's from the menu, a
     * refund's from the registered sale receipt (`product_id` null). Nothing is sent or changed, and the provider is not
     * asked: when it turns out to hold the receipt after all, the retry records that one, with its old lines.
     * `can_rebuild` false (`new_lines` null): `blocked_reason` says why (`already_issued`, `receipt_withdrawn`,
     * `platform_receipt`, `receipt_busy`, `may_be_registered`, `sale_changed`, `mxik_missing`, `invalid_document`,
     * `original_receipt_invalid`; `not_rebuildable`: not the receipt of a bill or a refund; `only_unanswered`: the
     * provider did not refuse it, only did not answer), and a retry sends the same lines (`sale_changed` with another
     * total: it answers 409).
     *
     * `new_lines` and `vat_total.new` keep the tax regime of the day of the sale (`tax_regime.stored`; a refund: its
     * sale's), and the retry sends them so without asking. `current_regime_vat_total`: the VAT with
     * `accept_regime_change: true`, in the store's regime of today (`tax_regime.current`); null: there is nothing to
     * choose (a refund, or lines that cannot be made). Another store's receipt: 404.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::PREVIEW . '}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        $receipt = $this->receipt($request, $uuid, Permission::SETTINGS_MANAGE);
        $preview = app(ReceiptRebuild::class)->preview($receipt);
        $lines = $preview['lines'];
        $card = FiscalReceiptController::present($receipt);

        return $this->success([
            'receipt' => $card,
            'can_rebuild' => $preview['can_rebuild'],
            'blocked_reason' => $preview['blocked']?->reason,
            'blocked_message' => $preview['blocked']?->getMessage(),
            'tax_regime' => $preview['tax_regime'],
            'total' => $card['total'],
            'vat_total' => ['old' => $card['vat_total'], 'new' => $lines !== null ? ReceiptRebuild::vatOf($lines)->toString() : null],
            'current_regime_vat_total' => $preview['current_vat']?->toString(),
            'old_lines' => $card['lines'],
            'new_lines' => $lines !== null ? array_map(fn (FiscalLine $line) => ReceiptRebuild::view($line, $preview['regime']), $lines) : null,
        ]);
    }
}
