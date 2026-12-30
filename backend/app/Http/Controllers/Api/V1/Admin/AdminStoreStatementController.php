<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ReadsStatementPeriod;
use App\Models\Store;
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
 * T2 (docs/BILLING.md "Davr akti"): a store's period statement as the RIZQIM team reads it (Moliya → the store's
 * card): the very figures the store sees (the same service, the same rows), plus the platform's own referral bonuses
 * on the store's orders and, when the ledger does not prove itself, what exactly is broken. Read only.
 */
#[Group('Admin')]
class AdminStoreStatementController extends AdminController
{
    use ReadsStatementPeriod;

    private const UNBALANCED_MESSAGE = "Akt chiqmadi: restoranning hisob yozuvlari o'zini isbotlamadi. Quyidagi tekshiruvlarga qarang.";

    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    private const DIAGNOSTICS = 'list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>';

    /**
     * A store's period statement
     *
     * The same statement the store gets at GET /owner/finance/statement (`from`/`to` in the store's timezone, at most
     * 366 days; amounts are decimal strings), with `store.status`, the ledger rows counted in full and `platform.
     * referral_bonus` (the referral bonuses the platform paid on this store's orders in the period: the platform's
     * cost, never the store's money). A deleted store's statement can be read too. 409 `statement_unbalanced`: the
     * ledger does not prove itself; `data.diagnostics` names each failed check (`invariant`: balance, partition,
     * chain, amount, netting_mirror, live_balance, pre_ledger_balance, chronology, net), the account and the ledger
     * row to look at. 404 `not_found`: no such store. 422: the period is not valid (as for the store's endpoint;
     * `from` not after today in the store's timezone).
     */
    #[QueryParameter('from', description: "Davr boshi, YYYY-MM-DD (restoran vaqti).", type: 'string', required: true)]
    #[QueryParameter('to', description: "Davr oxiri, YYYY-MM-DD (restoran vaqti), shu kun ham kiradi.", type: 'string', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . StatementResult::ADMIN_SHAPE . '}')]
    #[ApiDocResponse(409, type: 'array{success: false, message: string, code: string, data: array{reason: string, diagnostics: ' . self::DIAGNOSTICS . '}}')]
    #[ApiDocResponse(404, type: self::ERROR)]
    #[ApiDocResponse(422, type: 'array{success: false, message: string, errors: array<string, list<string>>}')]
    public function show(Request $request, int $id): JsonResponse
    {
        $store = $this->store($id);
        [$from, $to] = $this->statementPeriod($request, $store);

        return $this->success($this->statement($request, $store, $from, $to)->toArray(true));
    }

    /**
     * A store's period statement as a file
     *
     * `format` = `xlsx` or `csv`: the statement and every ledger row behind it (with who performed each row). Needs
     * admin.export as well; each export is recorded in the audit log under the store (`admin.finance.
     * statement_exported`). 422 `too_many_rows`: more ledger rows than a file may hold (csv: 200 000, xlsx: 100 000);
     * 422 also for a period or `format` that is not valid. 403: no finance.view or no export. 404 `not_found`. 409
     * `statement_unbalanced` with `data.diagnostics`, as for the statement.
     */
    #[QueryParameter('from', description: "Davr boshi, YYYY-MM-DD (restoran vaqti).", type: 'string', required: true)]
    #[QueryParameter('to', description: "Davr oxiri, YYYY-MM-DD (restoran vaqti), shu kun ham kiradi.", type: 'string', required: true)]
    #[QueryParameter('format', description: 'Fayl turi.', type: StatementFormat::class, required: true)]
    #[ApiDocResponse(403, type: self::ERROR)]
    #[ApiDocResponse(404, type: self::ERROR)]
    #[ApiDocResponse(409, type: 'array{success: false, message: string, code: string, data: array{reason: string, diagnostics: ' . self::DIAGNOSTICS . '}}')]
    #[ApiDocResponse(422, 'too_many_rows (code), or a validation error (errors)', type: 'array{success: false, message: string, code?: string, data?: array{reason: string}, errors?: array<string, list<string>>}')]
    public function export(Request $request, int $id): BinaryFileResponse
    {
        $store = $this->store($id);
        [$from, $to, $format] = $this->statementPeriod($request, $store, true);
        $result = $this->statement($request, $store, $from, $to);

        $export = app(StoreStatementExport::class);
        $rows = $export->rowsTotal($result, true);
        if ($rows > StoreStatementExport::maxRows($format)) {
            throw new HttpResponseException($this->refuse("Davrda yozuvlar juda ko'p (" . StoreStatementExport::maxRows($format) . ' tadan ortiq). Qisqaroq davrni tanlang.', 'too_many_rows', 422));
        }

        // The store is the entry's subject and its store_id: the audit log's per-store filter finds the export
        $path = $this->statementFile($export, $result, $format, true, fn () => app(AuditLogger::class)->record('admin.finance.statement_exported', $store, [], [], [
            'store_id' => $id,
            'from' => $from,
            'to' => $to,
            'format' => $format->value,
            'rows' => $rows,
        ], [
            'actor' => $this->member($request),
            'device' => null,
            'store_id' => (int) $store->id,
            'branch_id' => null,
            'ip' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]));

        return response()->download($path, StoreStatementExport::filename($result, $format), [
            'Content-Type' => $format->contentType(),
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    private function store(int $id): Store
    {
        $store = Store::withTrashed()->find($id);
        if ($store === null) {
            throw new HttpResponseException($this->refuse('Restoran topilmadi.', 'not_found', 404));
        }

        return $store;
    }

    private function statement(Request $request, Store $store, string $from, string $to): StatementResult
    {
        try {
            return app(StoreStatementService::class)->build($store, $from, $to);
        } catch (StatementUnbalanced $problem) {
            app(StatementUnbalancedReporter::class)->report($store, $problem, $from, $to, $this->member($request));

            throw new HttpResponseException($this->refuse(self::UNBALANCED_MESSAGE, StatementUnbalanced::CODE, 409, ['diagnostics' => $problem->violations]));
        }
    }
}
