<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Models\Payment;
use App\Services\Payment\Fiscal\OnlineFiscalRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Wave F (review S3): the RIZQIM team's decision on a payment whose provider reported a receipt of its own although
 * RIZQIM issues the order's receipt (payload.fiscal.provider_receipt_reported; alert `ofd_marketplace` /
 * provider_receipt). Until it is resolved RIZQIM's own receipt is held (not sent), so the tax service never gets two
 * receipts for one sale by our doing.
 *
 * After checking with the provider and at the OFD (docs/OPERATIONS.md section 43):
 *  - the provider's receipt is real: resolve with --keep-held. Ours stays unsent for good; the alert closes;
 *  - the provider's report was wrong (no receipt at the tax service): resolve without it. The hold ends: the next
 *    `ofd:reconcile` run queues a receipt that was never written, a failed one is sent with "Qayta yuborish".
 */
class OfdProviderReceiptResolveCommand extends Command
{
    protected $signature = 'ofd:provider-receipt:resolve
        {payment : the payment id (the alert and the OFD screen show it)}
        {--keep-held : the provider\'s receipt is real: RIZQIM\'s own receipt is never sent}
        {--note= : who decided and why (kept on the payment)}';

    protected $description = 'OFD marketplace: resolve a payment whose provider reported a receipt of its own';

    public function handle(OnlineFiscalRecorder $recorder): int
    {
        $id = (string) $this->argument('payment');
        $payment = ctype_digit($id) ? Payment::with(['order' => fn ($query) => $query->withTrashed()])->find((int) $id) : null;
        if ($payment === null || !MarketplaceFiscalRoute::isOfd($payment->order)) {
            $this->error("OFD marketpleys yo'lidagi bunday to'lov topilmadi: {$id}");

            return self::FAILURE;
        }
        $fiscal = is_array(($payment->payload ?? [])['fiscal'] ?? null) ? $payment->payload['fiscal'] : [];
        if (empty($fiscal['provider_receipt_reported'])) {
            $this->error("Bu to'lov uchun provayder o'z chekini xabar qilmagan: hal qiladigan narsa yo'q.");

            return self::FAILURE;
        }

        $keep = (bool) $this->option('keep-held');
        $note = mb_substr(trim((string) $this->option('note')), 0, 300);
        // --keep-held leaves the report flag as it is and only acknowledges it: the hold reads both
        $recorder->mark($payment, $keep
            ? ['provider_receipt_acknowledged_at' => now()->toIso8601String(), 'provider_receipt_note' => $note !== '' ? $note : null]
            : ['provider_receipt_resolved_at' => now()->toIso8601String(), 'provider_receipt_note' => $note !== '' ? $note : null]);
        Log::warning('OFD marketplace: a provider-reported receipt was resolved by the team', [
            'payment_id' => $payment->id, 'order_id' => $payment->order_id, 'store_id' => $payment->store_id, 'keep_held' => $keep,
        ]);

        $this->info($keep
            ? "Belgilandi: provayder cheki haqiqiy, RIZQIM cheki yuborilmaydi (to'lov #{$payment->id})."
            : "Belgilandi: provayder cheki yo'q. RIZQIM cheki endi ushlab turilmaydi (to'lov #{$payment->id}): " . "yozilmagan chekni ofd:reconcile navbatga qo'yadi, muvaffaqiyatsiz chek «Qayta yuborish» bilan yuboriladi.");

        return self::SUCCESS;
    }
}
