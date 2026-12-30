<?php

namespace App\Http\Controllers\Api\V1\Management;

use App\Http\Controllers\Api\V1\Concerns\ReadsStatementPeriod;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\Reports\Statement\StatementFormat;
use App\Services\Finance\Reports\Statement\StatementResult;
use App\Services\Finance\Reports\Statement\StatementUnbalanced;
use App\Services\Finance\Reports\Statement\StatementUnbalancedReporter;
use App\Services\Finance\Reports\Statement\StoreStatementExport;
use App\Services\Finance\Reports\Statement\StoreStatementService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * T2 (docs/BILLING.md "Davr akti"): the store's money statement for a period — what each of its two balances (the
 * wallet RIZQIM owes the store, the debt the store owes RIZQIM) was at the start, every kind of movement, and what
 * it is at the end. Read only: computed from the two ledgers on every call, nothing is stored and nothing is cached.
 * finance.view (the owner; a manager the owner granted it to), never a terminal PIN session, and never a caller bound
 * to one branch: the ledgers have no branch, so the figures are always the whole store's.
 *
 * A statement that does not prove itself is never shown: 409 `statement_unbalanced` with no figures, and the RIZQIM
 * team is told (Monitoring alert `statement_unbalanced`).
 */
#[Group('Owner: finance history', "Qarz hisobi, hamyon, pul yechish so'rovlari va onlayn to'lovlar tarixi (P2-12).")]
class StatementController extends ManagementController
{
    use ReadsStatementPeriod;

    public const UNBALANCED_MESSAGE = 'Akt vaqtincha tayyor emas: hisob yozuvlari tekshirilmoqda. RIZQIM jamoasi xabardor.';

    /**
     * Period statement (Davr akti)
     *
     * `from`/`to`: the first and the last day (YYYY-MM-DD) in the store's timezone, both included, at most 366 days.
     * `accounts.wallet` (what RIZQIM holds for the store: a positive amount raises it) and `accounts.debt` (what the
     * store owes RIZQIM: a positive amount raises it): `opening` + every line's `amount` = `closing`, to the tiyin;
     * `lines` always lists every line, zeros included; `rows_count` is the ledger rows behind them. `summary`: the
     * same movements by meaning (`amount` as the business reads it, `net_effect` on wallet − debt; a payout's
     * netting moves both balances and has `net_effect` 0); the `net_effect` values add up to `net.change`. `net` =
     * wallet − debt. `info` is for reading only (delivered orders of the period by the day they were delivered; not
     * part of the balances: an order and its ledger rows can fall in different periods). `period.is_open`: the last
     * day has not ended yet, the closing balance is the balance now. Amounts are decimal strings, exactly as the
     * ledger holds them. Informational: not a signed reconciliation act.
     *
     * 403 `store_wide_report`: the caller is bound to one branch (checked before the period is read). 409
     * `statement_unbalanced`: the ledger does not prove itself for this period; no figures are returned and the
     * RIZQIM team is alerted. 422: the period is not valid (two YYYY-MM-DD days, `to` not before `from`, at most 366
     * days, `from` not after today in the store's timezone). `period.is_open` stays true for ten minutes after the
     * last day ended. At most 30 requests a minute per user.
     */
    #[QueryParameter('from', description: "Davr boshi, YYYY-MM-DD (restoran vaqti).", type: 'string', required: true)]
    #[QueryParameter('to', description: "Davr oxiri, YYYY-MM-DD (restoran vaqti), shu kun ham kiradi.", type: 'string', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . StatementResult::SHAPE . '}')]
    #[ApiDocResponse(403, type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(409, type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(422, type: 'array{success: false, message: string, errors: array<string, list<string>>}')]
    public function show(Request $request): JsonResponse
    {
        // The branch check first: a branch-bound caller is always answered 403, whatever they sent
        $store = $this->wholeStore($request);
        [$from, $to] = $this->statementPeriod($request, $store);

        return $this->success($this->statement($request, $store, $from, $to)->toArray());
    }

    /**
     * Period statement as a file
     *
     * The same statement as `format` = `xlsx` (sheets "Akt", "Hamyon yozuvlari", "Qarz yozuvlari") or `csv` (the same
     * tables one after another, UTF-8 with a BOM). The row sheets list every ledger row behind the figures (local
     * time, line, type, amount, balances, order code, invoice number, payout request, note with card numbers masked).
     * Amounts are text exactly as on the screen. Each export is recorded in the store's audit log
     * (`finance.statement_exported`). 422 `too_many_rows`: more ledger rows in the period than a file may hold
     * (csv: 200 000, xlsx: 100 000) — ask for a shorter one; 422 also for a period or `format` that is not valid.
     * 403 / 409 as for the statement.
     */
    #[QueryParameter('from', description: "Davr boshi, YYYY-MM-DD (restoran vaqti).", type: 'string', required: true)]
    #[QueryParameter('to', description: "Davr oxiri, YYYY-MM-DD (restoran vaqti), shu kun ham kiradi.", type: 'string', required: true)]
    #[QueryParameter('format', description: 'Fayl turi.', type: StatementFormat::class, required: true)]
    #[ApiDocResponse(403, type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(409, type: 'array{success: false, message: string, data: array{reason: string}}')]
    #[ApiDocResponse(422, 'too_many_rows (data.reason), or a validation error (errors)', type: 'array{success: false, message: string, data?: array{reason: string}, errors?: array<string, list<string>>}')]
    public function export(Request $request): BinaryFileResponse
    {
        $store = $this->wholeStore($request);
        [$from, $to, $format] = $this->statementPeriod($request, $store, true);
        $result = $this->statement($request, $store, $from, $to);

        $export = app(StoreStatementExport::class);
        $rows = $export->rowsTotal($result, false);
        if ($rows > StoreStatementExport::maxRows($format)) {
            throw new HttpResponseException($this->error("Davrda yozuvlar juda ko'p (" . StoreStatementExport::maxRows($format) . ' tadan ortiq). Qisqaroq davrni tanlang.', ['reason' => 'too_many_rows'], 422));
        }

        $path = $this->statementFile($export, $result, $format, false, fn () => app(AuditLogger::class)->record('finance.statement_exported', $store, [], [], [
            'from' => $from,
            'to' => $to,
            'format' => $format->value,
            'rows' => $rows,
        ], ['actor' => $request->user(), 'store_id' => (int) $store->id, 'branch_id' => null]));

        return response()->download($path, StoreStatementExport::filename($result, $format), [
            'Content-Type' => $format->contentType(),
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    private function wholeStore(Request $request): Store
    {
        $store = $this->currentStore($request);
        $user = $request->user();
        if (!$user instanceof User || $this->permissions->actingBranchId($user) !== null) {
            throw new HttpResponseException($this->error("Davr akti butun restoran bo'yicha tuziladi: uni filialga biriktirilmagan xodim ko'ra oladi.", ['reason' => 'store_wide_report'], 403));
        }

        return $store;
    }

    private function statement(Request $request, Store $store, string $from, string $to): StatementResult
    {
        try {
            return app(StoreStatementService::class)->build($store, $from, $to);
        } catch (StatementUnbalanced $problem) {
            $user = $request->user();
            app(StatementUnbalancedReporter::class)->report($store, $problem, $from, $to, $user instanceof User ? $user : null);

            // No figure and no diagnostics for the store: a wrong number shown once is worse than a page that waits
            throw new HttpResponseException($this->error(self::UNBALANCED_MESSAGE, ['reason' => StatementUnbalanced::CODE], 409));
        }
    }
}
