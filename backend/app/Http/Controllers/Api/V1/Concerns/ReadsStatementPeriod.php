<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Store;
use App\Services\Finance\Reports\Statement\StatementFormat;
use App\Services\Finance\Reports\Statement\StatementResult;
use App\Services\Finance\Reports\Statement\StoreStatementExport;
use App\Services\Finance\Reports\Statement\StoreStatementService;
use App\Support\StoreTimezone;
use App\Support\UzValidation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * T2: the period (and the file format) of a store statement, validated the same way for the store's own endpoint and
 * the admin one: both days required (YYYY-MM-DD strings, real calendar days), `to` not before `from`, at most
 * StoreStatementService::MAX_DAYS days, `from` not after today in the store's timezone (a period that has not begun
 * has nothing to state). `format` is read only when a file is asked for.
 */
trait ReadsStatementPeriod
{
    /**
     * @return array{0: string, 1: string, 2: StatementFormat}
     */
    protected function statementPeriod(Request $request, Store $store, bool $withFormat = false): array
    {
        $rules = [
            'from' => 'bail|required|string|date_format:Y-m-d|after_or_equal:2020-01-01',
            'to' => 'bail|required|string|date_format:Y-m-d|before_or_equal:2100-01-01',
        ];
        if ($withFormat) {
            $rules['format'] = ['bail', 'required', 'string', Rule::enum(StatementFormat::class)];
        }

        $data = $request->validate($rules, UzValidation::messages([
            'from.string' => "Sana noto'g'ri (YYYY-MM-DD).",
            'from.date_format' => "Sana noto'g'ri (YYYY-MM-DD).",
            'from.after_or_equal' => "Sana noto'g'ri (YYYY-MM-DD).",
            'to.string' => "Sana noto'g'ri (YYYY-MM-DD).",
            'to.date_format' => "Sana noto'g'ri (YYYY-MM-DD).",
            'to.before_or_equal' => "Sana noto'g'ri (YYYY-MM-DD).",
            'format.required' => 'Fayl turini tanlang (csv yoki xlsx).',
            'format.string' => "Fayl turi noto'g'ri (csv yoki xlsx).",
            'format.enum' => "Fayl turi noto'g'ri (csv yoki xlsx).",
        ]), ['from' => 'Davr boshi', 'to' => 'Davr oxiri', 'format' => 'Fayl turi']);

        // Both are YYYY-MM-DD by now, so they compare as text
        $from = (string) $data['from'];
        $to = (string) $data['to'];
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => ["Davr oxiri boshidan oldin bo'lishi mumkin emas."]]);
        }
        $days = (int) CarbonImmutable::parse($from, 'UTC')->diffInDays(CarbonImmutable::parse($to, 'UTC')) + 1;
        if ($days > StoreStatementService::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => ["Davr ko'pi bilan " . StoreStatementService::MAX_DAYS . " kun bo'lishi mumkin."]]);
        }
        if ($from > CarbonImmutable::now(StoreTimezone::of($store))->format('Y-m-d')) {
            throw ValidationException::withMessages(['from' => ["Davr boshi bugundan keyin bo'lishi mumkin emas."]]);
        }

        return [$from, $to, $withFormat ? StatementFormat::from((string) $data['format']) : StatementFormat::XLSX];
    }

    /**
     * Builds the file in a temp file and runs $audit (the export's audit entry) before the file may leave. Whatever
     * fails — the writer, the disk, the audit entry — the temp file is removed and the failure is rethrown: no file
     * without its entry, nothing left behind.
     *
     * @param  \Closure(): mixed  $audit
     */
    protected function statementFile(StoreStatementExport $export, StatementResult $result, StatementFormat $format, bool $admin, \Closure $audit): string
    {
        // A workbook of the cap's size takes tens of seconds to write: the request's time limit is raised, never
        // lowered (0 = no limit, as on the command line and under a long-running worker)
        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0 && $limit < StoreStatementExport::TIME_LIMIT_SECONDS) {
            set_time_limit(StoreStatementExport::TIME_LIMIT_SECONDS);
        }

        $path = tempnam(sys_get_temp_dir(), 'rizqim-statement-');
        if ($path === false) {
            throw new \RuntimeException('The statement file could not be created.');
        }

        try {
            $export->write($result, $format, $path, $admin);
            $audit();
        } catch (\Throwable $e) {
            @unlink($path);

            throw $e;
        }

        return $path;
    }
}
