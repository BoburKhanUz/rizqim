<?php

namespace App\Domain\Fiscal\Ofd;

use App\Models\OfdDailyReport;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Wave F: the daily report `DReportInfo` (technical instruction v6.5, 4.3 and 6.3) — per VFM and per Tashkent
 * calendar day, the number of receipts and their cash, non-cash and VAT totals for sales and refunds of the three
 * receipt kinds, signed like a receipt and sent to `POST {base}/emp/v3/dreport`.
 *
 * The figures are the `accepted` rows of the send journal (ofd_marketplace_receipts) by the day of their `Time`, over
 * every store: a platform job (scheduler or console: the login role, no tenant bound), never a tenant request.
 *
 * One row of ofd_daily_reports per (VFM, day) keeps what was sent and what the OFD said:
 *  - a day without accepted receipts sends nothing and writes nothing;
 *  - a day already `accepted` with the same figures is left alone (running the command again is harmless);
 *  - a day `accepted` with other figures (a receipt of that day was accepted after the report went out) is sent
 *    again with the new figures;
 *  - anything else (no answer, an error code) stays `pending` (retryable) or `failed` and is sent again by the next
 *    hourly run, at most MAX_ATTEMPTS times with the same figures (new figures start a new round); after that it
 *    waits for `ofd:daily-report --force` and the alert `ofd_marketplace` names it.
 *
 * Nothing here touches a payment, an order or a receipt.
 */
class OfdDailyReportSender
{
    /** Automatic sends of one (VFM, day) with the same figures: the hourly runs of one day. New figures start anew */
    public const MAX_ATTEMPTS = 24;

    /**
     * How many ended days the scheduled run looks back (late-accepted receipts, reports that did not go through):
     * config fiscal.ofd_marketplace.daily_report_days, 7 by default (a receipt may be accepted days after its `Time`:
     * the fiscal retries run for hours, a failed one is sent again by hand).
     */
    public static function lookbackDays(): int
    {
        return max(1, min(31, (int) config('fiscal.ofd_marketplace.daily_report_days', 7)));
    }

    private const KINDS = [
        OfdReceiptMapper::RECEIPT_TYPE_SALE => 'PurchaseReceipt',
        OfdReceiptMapper::RECEIPT_TYPE_ADVANCE => 'AdvanceReceipt',
        OfdReceiptMapper::RECEIPT_TYPE_CREDIT => 'CreditReceipt',
    ];

    public function __construct(
        private readonly OfdSigner $signer,
        private readonly OfdClient $client,
        private readonly OfdTerminals $terminals,
    ) {}

    /**
     * Whether the scheduled report is switched on: the master switch and the report's own flag.
     */
    public static function enabled(): bool
    {
        return OfdMarketplace::enabled() && (bool) config('fiscal.ofd_marketplace.daily_report', true);
    }

    /**
     * The scheduled run: every day of the last lookbackDays() that has ended (Tashkent time), every VFM of the
     * configured environment.
     *
     * @return list<array{terminal_id: string, date: string, outcome: string, detail: string|null}>
     */
    public function run(bool $force = false): array
    {
        $today = CarbonImmutable::now(OfdMarketplace::timezone())->startOfDay();
        $results = [];
        for ($back = self::lookbackDays(); $back >= 1; $back--) {
            array_push($results, ...$this->sendDay($today->subDays($back)->toDateString(), $force));
        }

        return $results;
    }

    /**
     * Every VFM of the configured environment for one day (Y-m-d, Tashkent time).
     *
     * @return list<array{terminal_id: string, date: string, outcome: string, detail: string|null}>
     */
    public function sendDay(string $date, bool $force = false): array
    {
        [$from, $until] = $this->bounds($date);
        if ($until->gt(CarbonImmutable::now())) {
            throw new \InvalidArgumentException("{$date}: kun hali tugamagan (hisobot tugagan kun uchun yuboriladi).");
        }

        // Also a VFM retired since: its receipts of that day are reported under its own number and key
        $terminals = OfdTerminal::where('environment', OfdMarketplace::environment())->orderBy('id')->get();
        $busy = OfdMarketplaceReceipt::query()
            ->where('status', OfdMarketplaceReceipt::ACCEPTED)
            ->where('receipt_time', '>=', $from)->where('receipt_time', '<', $until)
            ->whereIn('terminal_id', $terminals->pluck('terminal_id')->all())
            ->distinct()->pluck('terminal_id')->all();

        $results = [];
        foreach ($terminals as $terminal) {
            if (in_array($terminal->terminal_id, $busy, true)) {
                $results[] = $this->send($terminal, $date, $force);
            }
        }

        return $results;
    }

    /**
     * One VFM, one day. Outcomes: `empty` (no receipts: nothing sent), `unchanged` (already accepted with these
     * figures), `accepted`, `pending` (will be retried), `failed` (the OFD refused it), `gave_up` (MAX_ATTEMPTS
     * reached: only with $force).
     *
     * @return array{terminal_id: string, date: string, outcome: string, detail: string|null}
     */
    public function send(OfdTerminal $terminal, string $date, bool $force = false): array
    {
        $result = fn (string $outcome, ?string $detail = null) => ['terminal_id' => $terminal->terminal_id, 'date' => $date, 'outcome' => $outcome, 'detail' => $detail];

        $totals = $this->totals($terminal->terminal_id, $date);
        if ($totals['TotalCount'] === 0) {
            return $result('empty');
        }

        $report = $this->row($terminal->terminal_id, $date, $totals);
        if ($report->status === OfdDailyReport::ACCEPTED && $report->totals == $totals) {
            return $result('unchanged');
        }
        // The limit is per figures: a day whose figures changed (a receipt of it was accepted later) is a new report
        // and gets its own round of attempts, however many the earlier figures used up
        $changed = $report->totals != $totals;
        if (!$force && !$changed && (int) $report->attempts >= self::MAX_ATTEMPTS) {
            return $result('gave_up', "{$report->attempts} marta yuborildi: php artisan ofd:daily-report --date={$date} --force");
        }

        try {
            $der = $this->signer->sign(OfdReceiptMapper::encode($totals), $terminal);
        } catch (OfdSigningException $e) {
            // Nothing was sent: not an attempt
            $report->forceFill(['totals' => $totals, 'status' => OfdDailyReport::PENDING])->save();

            return $result('pending', $e->getMessage());
        }

        // Counted before the send, atomically: a run that dies mid-call still shows
        if ($changed) {
            OfdDailyReport::whereKey($report->id)->update(['attempts' => 0, 'updated_at' => now()]);
        }
        OfdDailyReport::whereKey($report->id)->increment('attempts', 1, ['totals' => json_encode($totals), 'status' => OfdDailyReport::PENDING, 'sent_at' => now()]);

        try {
            $answer = $this->client->sendDailyReport($der, $terminal->environment);
        } catch (OfdTransportException $e) {
            return $result('pending', $e->getMessage());
        }

        if ($answer->accepted()) {
            if ($answer->terminalId !== null && $answer->terminalId !== $terminal->terminal_id) {
                OfdDailyReport::whereKey($report->id)->update(['response' => json_encode($answer->raw), 'updated_at' => now()]);
                Log::error('OFD marketplace: the daily report answer names another VFM than the one sent', ['sent' => $terminal->terminal_id, 'answered' => $answer->terminalId, 'date' => $date]);

                return $result('pending', "OFD javobidagi VFM ({$answer->terminalId}) yuborilganiga mos emas.");
            }
            OfdDailyReport::whereKey($report->id)->update(['status' => OfdDailyReport::ACCEPTED, 'response' => json_encode($answer->raw), 'updated_at' => now()]);
            $this->terminals->clearSignatureRejected($terminal);

            return $result('accepted');
        }

        if ($answer->code === OfdErrorCode::SIGNATURE->value) {
            $this->terminals->flagSignatureRejected($terminal);
        }
        $status = $answer->retryable() ? OfdDailyReport::PENDING : OfdDailyReport::FAILED;
        OfdDailyReport::whereKey($report->id)->update(['status' => $status, 'response' => json_encode($answer->raw), 'updated_at' => now()]);
        if (!$answer->retryable()) {
            Log::error('OFD marketplace: the daily report was refused', ['terminal_id' => $terminal->terminal_id, 'date' => $date, 'code' => $answer->code, 'message' => $answer->message]);
        }

        return $result($status, 'OFD: ' . $answer->describe());
    }

    /**
     * The DReportInfo object of one VFM and one Tashkent day: integers only (counts, tiyin).
     *
     * @return array{ReportDate: string, TotalCount: int, PurchaseReceipt: array<string, array<string, int>>, AdvanceReceipt: array<string, array<string, int>>, CreditReceipt: array<string, array<string, int>>}
     */
    public function totals(string $terminalId, string $date): array
    {
        [$from, $until] = $this->bounds($date);

        // Over every store, hence never inside a tenant request (the journal is under the tenant policy)
        $rows = DB::table('ofd_marketplace_receipts')
            ->where('terminal_id', $terminalId)
            ->where('status', OfdMarketplaceReceipt::ACCEPTED)
            ->where('receipt_time', '>=', $from)->where('receipt_time', '<', $until)
            ->groupBy('kind', 'is_refund')
            ->selectRaw('kind, is_refund, count(*) AS receipts, coalesce(sum(cash), 0) AS cash, coalesce(sum(card), 0) AS card, coalesce(sum(vat), 0) AS vat')
            ->get();

        $empty = ['Count' => 0, 'Cash' => 0, 'Card' => 0, 'VAT' => 0];
        $info = ['ReportDate' => $date, 'TotalCount' => 0];
        foreach (self::KINDS as $name) {
            $info[$name] = ['Sale' => $empty, 'Refund' => $empty];
        }
        foreach ($rows as $row) {
            $name = self::KINDS[(int) $row->kind] ?? null;
            if ($name === null) {
                continue;
            }
            $info[$name][$row->is_refund ? 'Refund' : 'Sale'] = [
                'Count' => (int) $row->receipts,
                'Cash' => (int) $row->cash,
                'Card' => (int) $row->card,
                'VAT' => (int) $row->vat,
            ];
            $info['TotalCount'] += (int) $row->receipts;
        }

        return $info;
    }

    /**
     * The (VFM, day) rows that were not accepted and are older than $hours: for the alert.
     *
     * @return list<array{terminal_id: string, date: string, status: string, attempts: int}>
     */
    public function stuck(int $hours = 6, int $limit = 10): array
    {
        return OfdDailyReport::query()
            ->where('status', '!=', OfdDailyReport::ACCEPTED)
            ->where('created_at', '<', now()->subHours($hours))
            ->orderBy('report_date')
            ->limit($limit)
            ->get()
            ->map(fn (OfdDailyReport $report) => [
                'terminal_id' => $report->terminal_id,
                'date' => $report->report_date->toDateString(),
                'status' => $report->status,
                'attempts' => (int) $report->attempts,
            ])
            ->all();
    }

    /**
     * The row of (VFM, day), created `pending` when there is none. Two runs at once meet on the unique pair.
     *
     * @param  array<string, mixed>  $totals
     */
    private function row(string $terminalId, string $date, array $totals): OfdDailyReport
    {
        $find = fn () => OfdDailyReport::where('terminal_id', $terminalId)->whereDate('report_date', $date)->first();

        $report = $find();
        if ($report !== null) {
            return $report;
        }
        try {
            // In a transaction of its own: a lost race rolls back to its savepoint, not the caller's transaction
            return DB::transaction(fn () => OfdDailyReport::create(['terminal_id' => $terminalId, 'report_date' => $date, 'totals' => $totals, 'status' => OfdDailyReport::PENDING]));
        } catch (UniqueConstraintViolationException $e) {
            return $find() ?? throw $e;
        }
    }

    /**
     * The UTC bounds [from, until) of a Tashkent calendar day.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function bounds(string $date): array
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(OfdMarketplace::timezone()));
        if ($day === false || $day->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException("Sana noto'g'ri: {$date} (YYYY-MM-DD kerak).");
        }
        $from = CarbonImmutable::instance($day)->utc();

        return [$from, $from->addDay()];
    }
}
