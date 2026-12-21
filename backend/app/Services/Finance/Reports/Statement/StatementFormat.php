<?php

namespace App\Services\Finance\Reports\Statement;

/**
 * T2: the file formats of the statement export.
 */
enum StatementFormat: string
{
    case CSV = 'csv';
    case XLSX = 'xlsx';

    public function contentType(): string
    {
        return match ($this) {
            self::CSV => 'text/csv; charset=UTF-8',
            self::XLSX => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }
}
