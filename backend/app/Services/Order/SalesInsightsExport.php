<?php

namespace App\Services\Order;

use App\Enums\CancelActor;
use App\Enums\CustomerOrdersBucket;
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

    /** T4 step 16: what a week below the minimum group shows instead of its numbers */
    public const SUPPRESSED_WEEK = "kam tashrif: ko'rsatilmaydi";

    /** T4 step 16: what a week that has not ended shows instead of its numbers */
    public const UNFINISHED_WEEK = "hafta tugamagan: ko'rsatilmaydi";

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
            // T4 step 16 (B4): the Mini App funnel and menu conversion (FunnelReportService)
            'funnel' => $this->funnel($data),
            'menu_conversion' => [$this->menuConversion($data)],
            // T4 step 14 (B2): the customer report and the cohort table (CustomerReportService, CohortReportService)
            'customers' => $this->customers($data),
            'cohorts' => $this->cohorts($data),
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

        return ['title' => $this->title('Hafta kunlari', $data), 'sheet' => 'Hafta kunlari', 'headers' => ['Hafta kuni', 'Kunlar soni', 'Buyurtmalar', 'Yetkazilgan', 'Tushum (so\'m)'], 'rows' => $rows];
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
            'headers' => ['Soat', "To'lovlar", 'Cheklar', 'Tushum (so\'m)', 'Onlayn buyurtmalar', 'Onlayn tushum (so\'m)', "Kuniga o'rtacha (so'm)"],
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

        return ['title' => $this->title('Soatlar bo\'yicha buyurtmalar', $data), 'sheet' => 'Soatlar (buyurtma)', 'headers' => ['Soat', 'Buyurtmalar', 'Yetkazilgan', 'Tushum (so\'m)'], 'rows' => $rows];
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
        $headers = ['Filial', 'Buyurtmalar', 'Yetkazilgan', 'Bekor qilingan', 'Bekor qilish ulushi (%)', 'Tushum (so\'m)', "O'rtacha chek (so'm)", "O'rtacha tayyorlash (soniya)", "O'rtacha yetkazish (soniya)"];
        $withDelta = $data['compare'] !== null;
        if ($withDelta) {
            array_push($headers, "Buyurtmalar o'zgarishi (%)", "Tushum o'zgarishi (so'm)", "Tushum o'zgarishi (%)");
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
                    ["Yo'qotilgan tushum (so'm)", Money::of($summary['lost_revenue'])],
                    ["To'lanmay bekor bo'lgan onlayn buyurtmalar", $data['unpaid_expired']['count']],
                    ["To'lanmay bekor bo'lganlar summasi (so'm)", Money::of($data['unpaid_expired']['lost_revenue'])],
                    ['Qaytarilgan buyurtmalar', $data['refunds']['refunded_orders']],
                    ['Qisman qaytarishlar (tasdiqlangan)', $data['refunds']['partial_count']],
                    ['Qisman qaytarishlar summasi (so\'m)', Money::of($data['refunds']['partial_amount'])],
                ],
            ],
            [
                'title' => "Sabab bo'yicha",
                'sheet' => "Sabab bo'yicha",
                'headers' => ['Sabab', 'Soni', "Yo'qotilgan tushum (so'm)"],
                'rows' => array_map(fn (array $row) => [$row['label'], $row['count'], Money::of($row['lost_revenue'])], $data['by_reason']),
            ],
            [
                'title' => "Kim bekor qildi",
                'sheet' => 'Kim bekor qildi',
                'headers' => ['Kim', 'Soni', "Yo'qotilgan tushum (so'm)"],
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

    // --- T4 step 16 (B4) ---

    /**
     * The funnel as its endpoint returns it: the steps (the weeks shown only) and the weeks; a week below the minimum
     * group, or one that has not ended, is a row with its Monday and the notice, no number.
     *
     * @param  array<string, mixed>  $data  FunnelReportService::funnel()
     * @return list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>
     */
    private function funnel(array $data): array
    {
        $percent = fn (?string $value): ?float => $value !== null ? (float) $value : null;
        $steps = array_map(fn (array $row) => [
            \App\Domain\Analytics\Funnel\FunnelStep::from($row['step'])->label(), $row['sessions'], $percent($row['of_previous']), $percent($row['of_first']),
        ], $data['steps']);
        $weeks = array_map(fn (array $row) => $row['shown']
            ? [$row['week_start'], $row['sessions'], $row['add_to_cart_sessions'], $row['checkout_sessions'], $row['order_sessions'], $row['confirmed_sessions'], $row['delivered_sessions'], $row['orders_without_session']]
            : [$row['week_start'], $row['reason'] === FunnelReportService::REASON_NOT_FINISHED ? self::UNFINISHED_WEEK : self::SUPPRESSED_WEEK, null, null, null, null, null, null], $data['weeks']);

        return [
            ['title' => $this->weeksTitle('Buyurtmagacha yo\'l (Mini App\'ga kirishlar)', $data), 'sheet' => 'Buyurtmagacha yo\'l', 'headers' => ['Qadam', 'Kirishlar', 'Oldingi qadamdan (%)', 'Birinchi qadamdan (%)'], 'rows' => $steps],
            [
                'title' => 'Haftalar',
                'sheet' => 'Haftalar',
                'headers' => ['Hafta boshi', 'Restoran sahifasi (kirishlar)', "Savatga qo'shildi", "Buyurtmaga o'tildi", 'Buyurtma berildi', 'Tasdiqlangan', 'Yetkazilgan', 'Kirishi yozilmagan buyurtmalar (Mini App va mobil ilova)'],
                'rows' => $weeks,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  FunnelReportService::menuConversion()
     * @return array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}
     */
    private function menuConversion(array $data): array
    {
        $rows = array_map(fn (array $row) => [
            $row['name'], $row['view_sessions'], $row['add_to_cart_sessions'], $row['ordered_quantity']->toNumber(), $row['cart_rate'] !== null ? (float) $row['cart_rate'] : null,
        ], $data['products']);

        return [
            'title' => $this->weeksTitle('Ko\'rilgan va savatga solingan taomlar', $data),
            'sheet' => 'Ko\'rilgan va solingan taomlar',
            'headers' => ['Taom', "Ko'rganlar (kirish)", "Savatga qo'shganlar (kirish)", 'Sotilgan miqdor', "Savatga qo'shish ulushi (%)"],
            'rows' => $rows,
        ];
    }

    /**
     * "Name: Monday — Sunday · time zone · the minimum group rule (and how many weeks it hid)".
     *
     * @param  array<string, mixed>  $data
     */
    private function weeksTitle(string $name, array $data): string
    {
        $period = $data['period'];
        $hidden = $data['suppressed_weeks'] > 0 ? ", {$data['suppressed_weeks']} ta hafta ko'rsatilmadi" : '';

        return "{$name}: {$period['from']} — {$period['to']} · {$period['timezone']} · faqat tugagan va kamida {$data['min_group']} mijoz kirgan haftalar{$hidden}";
    }

    // --- end T4 step 16 ---

    // --- T4 step 14 (B2) ---

    /**
     * The customer report as its endpoint returns it. The regulars are a code, a short name and their totals: a file
     * never has a phone, masked or not (T4 design 2, Q3); without a list (one branch) the sheet is left out.
     *
     * @param  array<string, mixed>  $data  CustomerReportService::report()
     * @return list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>
     */
    private function customers(array $data): array
    {
        $percent = fn (?string $value): ?float => $value !== null ? (float) $value : null;
        // New and returning are null for a caller bound to one branch and before the first night run: an empty cell
        $money = fn (?string $value): ?Money => $value !== null ? Money::of($value) : null;
        // As texts: a spreadsheet reads "3-4" and "5-9" as dates
        $buckets = [
            CustomerOrdersBucket::One->value => '1 ta',
            CustomerOrdersBucket::Two->value => '2 ta',
            CustomerOrdersBucket::ThreeToFour->value => '3–4 ta',
            CustomerOrdersBucket::FiveToNine->value => '5–9 ta',
            CustomerOrdersBucket::TenPlus->value => "10 va undan ko'p",
        ];
        $summary = $data['summary'];
        $tables = [
            [
                'title' => $this->title('Mijozlar', $data),
                'sheet' => 'Mijozlar',
                'headers' => ["Ko'rsatkich", 'Qiymat'],
                'rows' => [
                    ['Faol mijozlar', $summary['active']],
                    ['Yangi mijozlar', $summary['new']],
                    ['Qaytgan mijozlar', $summary['returning']],
                    ['Qaytgan mijozlar ulushi (%)', $percent($summary['repeat_rate'])],
                    ['Mijozlarning yetkazilgan buyurtmalari', $summary['delivered_orders']],
                    ["Bir mijozga o'rtacha buyurtma", $percent($summary['frequency'])],
                    ['Mijozlar tushumi (so\'m)', Money::of($summary['revenue'])],
                    ['Yangi mijozlar tushumi (so\'m)', $money($summary['new_revenue'])],
                    ['Qaytgan mijozlar tushumi (so\'m)', $money($summary['returning_revenue'])],
                    ['Mijoz buyurtmalaridan qisman qaytarilgan (so\'m)', Money::of($summary['partially_refunded'])],
                    ['Mijozsiz buyurtmalar (kassa, agregator)', $data['anonymous']['orders']],
                    ['Mijozsiz buyurtmalar tushumi (so\'m)', Money::of($data['anonymous']['revenue'])],
                ],
            ],
            [
                'title' => 'Oylar',
                'sheet' => 'Oylar',
                'headers' => ['Oy', 'Yangi', 'Qaytgan', 'Faol', '30 kunda qaytganlar (%)'],
                'rows' => array_map(fn (array $row) => [$row['month'], $row['new'], $row['returning'], $row['active'], $percent($row['returned_30d'])], $data['months']),
            ],
            [
                'title' => "Davrdagi buyurtmalar soni bo'yicha mijozlar",
                'sheet' => 'Buyurtmalar soni',
                'headers' => ['Buyurtmalar soni', 'Mijozlar'],
                'rows' => array_map(fn (array $row) => [$buckets[(string) $row['bucket']] ?? ((string) $row['bucket']) . ' ta', $row['customers']], $data['histogram']),
            ],
        ];
        if ($data['top'] !== null) {
            $tables[] = [
                'title' => 'Doimiy mijozlar (barcha davr)',
                'sheet' => 'Doimiy mijozlar',
                'headers' => ['Mijoz kodi', 'Mijoz', 'Buyurtmalar', 'Tushum (so\'m)', 'Oxirgi buyurtma'],
                'rows' => array_map(fn (array $row) => [$row['key'], $row['name'], $row['orders'], Money::of($row['revenue']), $row['last_order_on']], $data['top']),
            ];
        }

        return $tables;
    }

    /**
     * The cohort table: a sheet per figure (share that ordered, orders, revenue, revenue per customer), a row per
     * cohort month, a column per month since; a month that has not started is empty.
     *
     * @param  array<string, mixed>  $data  CohortReportService::report()
     * @return list<array{title: string, sheet: string, headers: list<string>, rows: list<list<int|float|string|Money|null>>}>
     */
    private function cohorts(array $data): array
    {
        $headers = ['Birinchi buyurtma oyi', 'Mijozlar'];
        for ($offset = 0; $offset < $data['months']; $offset++) {
            $headers[] = "{$offset}-oy";
        }
        $sheets = [
            'retention' => ['Oy mijozlari: qaytish (%)', 'Qaytish (%)', fn (?string $value) => $value !== null ? (float) $value : null],
            'orders' => ['Oy mijozlari: buyurtmalar', 'Buyurtmalar', fn (?int $value) => $value],
            'revenue' => ['Oy mijozlari: tushum (so\'m)', 'Tushum', fn (?string $value) => $value !== null ? Money::of($value) : null],
            'ltv' => ['Oy mijozlari: bir mijozga jami tushum (so\'m)', 'Bir mijozga tushum', fn (?string $value) => $value !== null ? Money::of($value) : null],
        ];

        $tables = [];
        foreach ($sheets as $figure => [$title, $sheet, $cell]) {
            $tables[] = [
                'title' => $tables === [] ? "{$title} · {$data['timezone']} · {$data['basis']}" : $title,
                'sheet' => $sheet,
                'headers' => $headers,
                'rows' => array_map(fn (array $row) => [$row['cohort'], $row['customers'], ...array_map($cell, $row[$figure])], $data['cohorts']),
            ];
        }

        return $tables;
    }

    // --- end T4 step 14 ---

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
