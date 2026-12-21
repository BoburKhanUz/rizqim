<?php

namespace App\Services\Order;

use App\Enums\CancelActor;
use App\Support\Money;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Plan steps 9 and 19 (docs/ANALYTICS_PLAN.md A.7): the weekday, heat map, hourly, branch, cancellation and quality
 * reports as CSV or XLSX, from the very arrays the JSON endpoints return (nothing is computed again here). A report is a
 * list of tables; a CSV writes them one under another, an Excel workbook gives each its own sheet (a short fixed name).
 * Every table starts with its title row (the period, time zone and basis are in it for the order reports). Money is a Money cell
 * (two decimals in a CSV, a number in Excel), a text is a string cell (never a formula), and no customer data is in any
 * of these reports.
 */
final class SalesInsightsExport
{
    public const REPORTS = ['weekdays', 'heatmap', 'hours', 'branches', 'cancellations', 'quality'];

    /** The Excel sheet name limit */
    private const SHEET_NAME_MAX = 31;

    /**
     * @param  array<string, mixed>  $data  the report as its endpoint returns it
     * @return list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>
     */
    public function tables(string $report, array $data): array
    {
        return match ($report) {
            'weekdays' => [$this->weekdays($data)],
            'heatmap' => [$this->heatmap($data)],
            'hours' => [$this->hours($data)],
            'sales_hours' => [$this->salesHours($data)],
            'branches' => [$this->branches($data)],
            'cancellations' => $this->cancellations($data),
            'quality' => $this->quality($data),
            default => [],
        };
    }

    /**
     * @param  list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>  $tables
     * @param  resource  $out
     */
    public function writeCsv($out, array $tables): void
    {
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($tables as $index => $table) {
            if ($index > 0) {
                $this->csvRow($out, []);
            }
            $this->csvRow($out, [$table['title']]);
            $this->csvRow($out, $table['headers']);
            foreach ($table['rows'] as $row) {
                $this->csvRow($out, $row);
            }
        }
    }

    /**
     * @param  list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>  $tables
     */
    public function writeXlsx(array $tables, string $path): void
    {
        $bold = (new Style())->setFontBold();
        $writer = new Writer();
        $writer->openToFile($path);

        foreach ($tables as $index => $table) {
            if ($index > 0) {
                $writer->addNewSheetAndMakeItCurrent();
            }
            $writer->getCurrentSheet()->setName(mb_substr($table['sheet'], 0, self::SHEET_NAME_MAX));
            $writer->addRow($this->xlsxRow([$table['title']], $bold));
            $writer->addRow($this->xlsxRow($table['headers'], $bold));
            foreach ($table['rows'] as $row) {
                $writer->addRow($this->xlsxRow($row));
            }
        }
        $writer->close();
    }

    public function filename(string $report, string $from, string $to, string $format): string
    {
        return sprintf('rizqim_%s_%s_%s.%s', $report, str_replace('-', '', $from), str_replace('-', '', $to), $format);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}
     */
    private function weekdays(array $data): array
    {
        $rows = array_map(fn (array $row) => [$row['label'], $row['days'], $row['orders'], $row['delivered'], Money::of($row['revenue'])], $data['weekdays']);

        return ['title' => $this->title('Hafta kunlari', $data), 'sheet' => 'Hafta kunlari', 'headers' => ['Hafta kuni', 'Kunlar soni', 'Buyurtmalar', 'Yetkazilgan', 'Tushum (UZS)'], 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}
     */
    private function heatmap(array $data): array
    {
        $headers = ['Hafta kuni'];
        for ($hour = 0; $hour < 24; $hour++) {
            $headers[] = sprintf('%02d:00', $hour);
        }
        $rows = array_map(fn (array $row) => [SalesInsightsService::WEEKDAYS[$row['weekday']], ...$row['hours']], $data['heatmap']['rows']);

        return ['title' => $this->title('Issiqlik xaritasi (buyurtmalar soni)', $data), 'sheet' => 'Issiqlik xaritasi', 'headers' => $headers, 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $data  HourlySales::build()
     * @return array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}
     */
    private function hours(array $data): array
    {
        $rows = array_map(fn (array $row) => [
            sprintf('%02d:00', $row['hour']), $row['payments'], $row['bills'], Money::of($row['revenue']), $row['online_orders'], Money::of($row['online_revenue']), Money::of($row['average_per_day']),
        ], $data['hours']);
        $rows[] = ['Jami', null, $data['totals']['bills'], Money::of($data['totals']['received']), null, null, null];
        $rows[] = ['Qaytarilgan', null, null, Money::of($data['totals']['refunded']), null, null, null];

        return [
            'title' => "Soatlar bo'yicha savdo (kassa to'lovlari)",
            'sheet' => 'Soatlar (kassa)',
            'headers' => ['Soat', "To'lovlar", 'Cheklar', 'Tushum (UZS)', 'Onlayn buyurtmalar', 'Onlayn tushum (UZS)', "Kuniga o'rtacha (UZS)"],
            'rows' => $rows,
        ];
    }

    /**
     * The orders placed by the hour of the day (`include=hours` of the sales report), on the `created_at` basis.
     *
     * @param  array<string, mixed>  $data  the sales report with `hours`
     * @return array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}
     */
    private function salesHours(array $data): array
    {
        $rows = array_map(fn (array $row) => [sprintf('%02d:00', $row['hour']), $row['orders'], $row['delivered'], Money::of($row['revenue'])], $data['hours']['rows']);

        return ['title' => $this->title('Soatlar bo\'yicha buyurtmalar', $data), 'sheet' => 'Soatlar (buyurtma)', 'headers' => ['Soat', 'Buyurtmalar', 'Yetkazilgan', 'Tushum (UZS)'], 'rows' => $rows];
    }

    /**
     * "Name: from — to · time zone · basis": the first row of every order report file.
     *
     * @param  array<string, mixed>  $data
     */
    private function title(string $name, array $data): string
    {
        $period = $data['period'];

        return "{$name}: {$period['from']} — {$period['to']} · {$period['timezone']} · {$period['basis']}";
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}
     */
    private function branches(array $data): array
    {
        $headers = ['Filial', 'Buyurtmalar', 'Yetkazilgan', 'Bekor qilingan', 'Bekor qilish ulushi (%)', 'Tushum (UZS)', "O'rtacha chek (UZS)", "O'rtacha tayyorlash (soniya)", "O'rtacha yetkazish (soniya)"];
        $withDelta = $data['compare'] !== null;
        if ($withDelta) {
            array_push($headers, "Buyurtmalar o'zgarishi (%)", "Tushum o'zgarishi (UZS)", "Tushum o'zgarishi (%)");
        }

        $line = function (array $row, string $name) use ($withDelta): array {
            $cells = [
                $name, $row['orders_count'], $row['delivered_count'], $row['canceled_count'],
                $row['cancel_rate'] !== null ? (float) $row['cancel_rate'] : null,
                Money::of($row['revenue']), Money::of($row['average_check']), $row['average_prep_seconds'], $row['average_delivery_seconds'],
            ];
            if ($withDelta) {
                $cells[] = $row['delta']['orders_count']['percent'] ?? null;
                $cells[] = isset($row['delta']) ? Money::of($row['delta']['revenue']['absolute']) : null;
                $cells[] = $row['delta']['revenue']['percent'] ?? null;
            }

            return $cells;
        };

        $rows = array_map(fn (array $row) => $line($row, $row['name'] ?? 'Filialsiz buyurtmalar'), $data['branches']);
        $rows[] = $line($data['totals'], 'Jami');

        return ['title' => $this->title('Filiallar', $data), 'sheet' => 'Filiallar', 'headers' => $headers, 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>
     */
    private function cancellations(array $data): array
    {
        $summary = $data['summary'];

        return [
            [
                'title' => $this->title('Bekor qilishlar', $data),
                'sheet' => 'Bekor qilishlar',
                'headers' => ["Ko'rsatkich", 'Qiymat'],
                'rows' => [
                    ['Buyurtmalar', $summary['orders_count']],
                    ['Bekor qilingan (bekor + rad)', $summary['canceled_count']],
                    ['Bekor qilish ulushi (%)', $summary['cancel_rate'] !== null ? (float) $summary['cancel_rate'] : null],
                    ["Yo'qotilgan tushum (UZS)", Money::of($summary['lost_revenue'])],
                    ["To'lanmay bekor bo'lgan onlayn buyurtmalar", $data['unpaid_expired']['count']],
                    ["To'lanmay bekor bo'lganlar summasi (UZS)", Money::of($data['unpaid_expired']['lost_revenue'])],
                    ['Qaytarilgan buyurtmalar', $data['refunds']['refunded_orders']],
                    ['Qisman qaytarishlar (tasdiqlangan)', $data['refunds']['partial_count']],
                    ['Qisman qaytarishlar summasi (UZS)', Money::of($data['refunds']['partial_amount'])],
                ],
            ],
            [
                'title' => "Sabab bo'yicha",
                'sheet' => "Sabab bo'yicha",
                'headers' => ['Sabab', 'Soni', "Yo'qotilgan tushum (UZS)"],
                'rows' => array_map(fn (array $row) => [$row['label'], $row['count'], Money::of($row['lost_revenue'])], $data['by_reason']),
            ],
            [
                'title' => "Kim bekor qildi",
                'sheet' => 'Kim bekor qildi',
                'headers' => ['Kim', 'Soni', "Yo'qotilgan tushum (UZS)"],
                'rows' => array_map(fn (array $row) => [CancelActor::from($row['actor'])->label(), $row['count'], Money::of($row['lost_revenue'])], $data['by_actor']),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>
     */
    private function quality(array $data): array
    {
        $ratings = $data['ratings'];

        return [
            [
                'title' => $this->title('Xizmat sifati', $data),
                'sheet' => 'Xizmat sifati',
                'headers' => ["Ko'rsatkich", 'Qiymat'],
                'rows' => [
                    ['Restoranga yetib kelgan buyurtmalar', $data['orders']],
                    ['Qabul qilingan', $data['accepted']],
                    ['Qabul qilish ulushi (%)', $data['acceptance_rate'] !== null ? (float) $data['acceptance_rate'] : null],
                    ['Bekor qilingan', $data['canceled']],
                    ['Bekor qilish ulushi (%)', $data['cancel_rate'] !== null ? (float) $data['cancel_rate'] : null],
                    ["O'rtacha qabul qilish vaqti (soniya)", $data['avg_accept_seconds']],
                    ["O'rtacha tayyorlash vaqti (soniya)", $data['avg_prep_seconds']],
                    ['Baholar soni', $ratings['count']],
                    ["O'rtacha baho", $ratings['average'] !== null ? (float) $ratings['average'] : null],
                    ['Ish vaqtida yopiq turgan vaqt (daqiqa)', $data['closed_minutes']],
                    ["Shundan restoranning o'zi yopgan (daqiqa)", $data['closed_minutes_by']['owner'] ?? null],
                    ["Shundan platforma to'xtatgan (daqiqa)", $data['closed_minutes_by']['platform'] ?? null],
                    ['Yopiq vaqt shu kundan hisoblangan', $data['closed_minutes_from'] ?? null],
                ],
            ],
            [
                'title' => 'Baholar taqsimoti',
                'sheet' => 'Baholar taqsimoti',
                'headers' => ['Baho', 'Soni'],
                'rows' => array_map(fn (int $count, int $index) => [(string) ($index + 1), $count], $ratings['distribution'], array_keys($ratings['distribution'])),
            ],
            [
                'title' => 'Baholar (haftalar)',
                'sheet' => 'Baholar (haftalar)',
                'headers' => ['Hafta boshi', 'Soni', "O'rtacha baho"],
                'rows' => array_map(fn (array $row) => [$row['date'], $row['count'], (float) $row['average']], $ratings['series']),
            ],
        ];
    }

    /**
     * A CSV line; a text a spreadsheet would read as a formula (=, +, -, @, tab, CR) gets a leading ' (as SalesReportService).
     *
     * @param  resource  $out
     * @param  list<int|float|string|Money|null>  $cells
     */
    private function csvRow($out, array $cells): void
    {
        fputcsv($out, array_map(function (int|float|string|Money|null $cell): string {
            if ($cell instanceof Money) {
                return $cell->toString();
            }
            $text = (string) $cell;

            return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($text) ? "'" . $text : $text;
        }, $cells), ',', '"', '');
    }

    /**
     * @param  list<int|float|string|Money|null>  $values
     */
    private function xlsxRow(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(function (int|float|string|Money|null $value): Cell {
            return match (true) {
                $value instanceof Money => Cell::fromValue($value->toFloat()),
                is_string($value) => new StringCell($value, null),
                default => Cell::fromValue($value),
            };
        }, $values), $style);
    }
}
