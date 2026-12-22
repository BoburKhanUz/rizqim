<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Domain\Fiscal\Ofd\OfdDailyReportSender;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Domain\Fiscal\Ofd\OfdReconciliation;
use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\AlertRule;
use App\Services\Admin\Monitoring\AlertFinding;

/**
 * Wave F (kind `ofd_marketplace`): what stands between RIZQIM's marketplace receipts and the OFD. Quiet while the
 * master switch (OFD_MARKETPLACE_ENABLED) is off. None of it stops an order or a payment: receipts wait and are
 * retried, stores stay on the payment provider's receipt.
 *
 * Subjects:
 *  - `certificate`: the active VFM's certificate expires within `threshold` days (warning), within
 *    `threshold_secondary` days or has expired (critical);
 *  - `terminal`: no active VFM for the configured environment, or no OFD address (critical);
 *  - `key`: the VFM's private key file is missing, unreadable or does not belong to the certificate (critical);
 *  - `signature`: the OFD refused the VFM's signature (code 5; ofd_terminals.signature_rejected_at) and no receipt
 *    was accepted since (critical);
 *    while any of these three holds new orders take the payment provider's receipt (OfdReadiness::canRegister);
 *  - `komitent`: stores that are switched on but were found missing from RIZQIM's komitent list by the nightly
 *    check (warning: their new orders take the provider's receipt);
 *  - `daily_report`: a daily report that the OFD has not accepted for hours (warning);
 *  - `missing_receipts`: paid payments of OFD-route orders that still have no sale receipt two hours later (warning;
 *    `ofd:reconcile` queues them again every hour);
 *  - `manual_refund`: a cancelled order whose money goes back by hand (Click, Payme) while its OFD sale receipt
 *    stands without a refund receipt (warning: the team issues it once the money is back);
 *  - `provider_receipt`: the payment provider reported a receipt of its own for an order RIZQIM receipts itself
 *    (critical: two receipts for one sale; ours is held if it had not gone out yet).
 */
class OfdCertificateCheck implements AlertCheck
{
    /** A daily report not accepted for this long is reported */
    private const REPORT_GRACE_HOURS = 6;

    public function __construct(
        private readonly OfdTerminals $terminals,
        private readonly OfdReadiness $readiness,
        private readonly OfdDailyReportSender $reports,
        private readonly OfdReconciliation $reconciliation,
    ) {}

    public function findings(AlertRule $rule): ?array
    {
        if (!OfdMarketplace::enabled()) {
            return [];
        }

        $warnDays = max(1, (int) $rule->threshold);
        $criticalDays = max(0, (int) ($rule->threshold_secondary ?? 7));
        $environment = OfdMarketplace::environment();
        $findings = [];

        $problems = $this->readiness->platformProblems();
        $missing = array_intersect_key($problems, array_flip(['terminal_missing', 'base_url_missing']));
        if ($missing !== []) {
            // True since review S4: the route decision refuses the OFD route while any of this holds
            $findings[] = new AlertFinding('terminal', implode(' ', $missing) . " Yangi marketpleys buyurtmalari to'lov provayderi cheki bilan ketmoqda; yozib bo'lingan cheklar kutib turibdi.", [
                'environment' => $environment,
                'problems' => array_keys($missing),
            ], null, 'critical');
        }
        if (isset($problems['key_mismatch'])) {
            $findings[] = new AlertFinding('key', $problems['key_mismatch'] . " Yangi buyurtmalar to'lov provayderi cheki bilan ketmoqda; yozib bo'lingan cheklar kutib turibdi.", ['environment' => $environment], null, 'critical');
        }

        $terminal = $this->terminals->active($environment);
        if ($terminal !== null) {
            $seconds = now()->diffInSeconds($terminal->not_after, false);
            $days = (int) floor($seconds / 86400);
            if ($seconds <= 0 || $days <= $warnDays) {
                $until = $terminal->not_after->copy()->setTimezone(OfdMarketplace::timezone())->format('d.m.Y');
                $findings[] = new AlertFinding('certificate', $seconds <= 0
                    ? "OFD marketpleys: VFM {$terminal->terminal_id} sertifikati muddati tugagan ({$until}): cheklar OFDga ketmayapti"
                    : "OFD marketpleys: VFM {$terminal->terminal_id} sertifikati {$days} kundan keyin tugaydi ({$until})", [
                        'terminal_id' => $terminal->terminal_id,
                        'environment' => $environment,
                        'expires_at' => $terminal->not_after->toIso8601String(),
                        'days_left' => $days,
                        'threshold_days' => $warnDays,
                        'critical_days' => $criticalDays,
                    ], null, $seconds <= 0 || $days <= $criticalDays ? 'critical' : 'warning');
            }

            if ($terminal->signature_rejected_at !== null) {
                $findings[] = new AlertFinding('signature', "OFD marketpleys: OFD VFM {$terminal->terminal_id} imzosini rad etdi (kod 5): sertifikat yaroqsiz yoki bekor qilingan bo'lishi mumkin. Yangi buyurtmalar to'lov provayderi cheki bilan ketmoqda, yozib bo'lingan cheklar kutib turibdi; tuzatilgach kutayotgan chekni «Qayta yuborish» bilan yuboring (qabul qilingan chek belgini olib tashlaydi)", [
                    'terminal_id' => $terminal->terminal_id,
                    'environment' => $environment,
                    'rejected_at' => $terminal->signature_rejected_at->toIso8601String(),
                ], null, 'critical');
            }
        }

        $dropped = $this->readiness->droppedStores();
        if ($dropped !== []) {
            $findings[] = new AlertFinding('komitent', count($dropped) . " ta ovqatxona RIZQIM komitentlari ro'yxatida yo'q (soliq qo'mitasi): ularning yangi buyurtmalari to'lov provayderi cheki bilan ketmoqda", [
                'stores' => $dropped,
            ], null, 'warning');
        }

        $stuck = $this->reports->stuck(self::REPORT_GRACE_HOURS);
        if ($stuck !== []) {
            $findings[] = new AlertFinding('daily_report', count($stuck) . ' ta OFD kunlik hisoboti qabul qilinmagan (eng eskisi ' . $stuck[0]['date'] . ')', [
                'reports' => $stuck,
            ], null, 'warning');
        }

        // Reviews S1-S3: what the reconciliation finds (computed at most every five minutes)
        $summary = $this->reconciliation->summary();
        if ($summary['missing_count'] > 0) {
            $blocked = count(array_filter($summary['missing'], fn (array $row) => $row['state'] === 'blocked'));
            $findings[] = new AlertFinding('missing_receipts', $summary['missing_count'] . " ta to'langan marketpleys buyurtmasining OFD sotuv cheki yo'q"
                . ($blocked > 0 ? " (ko'rsatilganlardan {$blocked} tasi ovqatxona ma'lumotlari to'liq emasligi uchun to'xtagan)" : '')
                . ": ofd:reconcile har soatda qayta navbatga qo'yadi, sababini OFD sahifasidan ko'ring", [
                    'count' => $summary['missing_count'],
                    'payments' => $summary['missing'],
                    'window_days' => OfdReconciliation::days(),
                ], null, 'warning');
        }
        if ($summary['manual_refund_count'] > 0) {
            $findings[] = new AlertFinding('manual_refund', $summary['manual_refund_count'] . " ta bekor qilingan buyurtmaning puli qo'lda qaytariladi (Click/Payme kabineti), OFD'da esa sotuv cheki bor, qaytarish cheki yo'q: "
                . "pul qaytarilgach OFD sahifasida «Qaytarish chekini chiqarish»ni bosing", [
                    'count' => $summary['manual_refund_count'],
                    'payments' => $summary['manual_refunds'],
                ], null, 'warning');
        }
        if ($summary['provider_receipt_count'] > 0) {
            $findings[] = new AlertFinding('provider_receipt', $summary['provider_receipt_count'] . " ta to'lov uchun to'lov provayderi o'z chekini xabar qildi, garchi chekni RIZQIM chiqarsa ham: soliq tomonida ikki chek bo'lishi mumkin. "
                . "Provayder bilan aniqlashtiring; RIZQIM cheki hali ketmagan bo'lsa u ushlab turibdi (ofd:provider-receipt:resolve)", [
                    'count' => $summary['provider_receipt_count'],
                    'payments' => $summary['provider_receipts'],
                ], null, 'critical');
        }

        return $findings;
    }
}
