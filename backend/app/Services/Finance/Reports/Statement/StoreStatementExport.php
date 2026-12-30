<?php

namespace App\Services\Finance\Reports\Statement;

use App\Support\PayoutView;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * T2 (docs/BILLING.md "Davr akti"): the statement as a file. XLSX: sheet "Akt" (the same figures the screen shows,
 * from StatementResult::toArray, nothing computed here), "Hamyon yozuvlari" and "Qarz yozuvlari" (every ledger row
 * behind the figures). CSV: the same tables one after another.
 *
 * Money is written as text exactly as the ledger holds it ("12345.67"): never through a float, so a file can be
 * compared with the screen character by character. Every cell is a string cell / an escaped CSV cell: a note is
 * typed by a person and must never become a formula. Card numbers in notes are masked. Rows are read in chunks by id
 * (never one buffered result), from the row after the period's cut up to the last row the figures were computed
 * from, so the lists and the figures describe the same rows. The store's own file never lists the platform's referral bonus rows (not the store's money: owner decision 3).
 */
class StoreStatementExport
{
    /** More ledger rows than this in a period: refuse (a shorter period is asked for) rather than build a huge file. */
    public const MAX_ROWS = 200000;

    /** A workbook is several times slower to write than a CSV (about 20 s per 200 000 rows): its cap is lower. */
    public const MAX_ROWS_XLSX = 100000;

    /** The time an export request may run (PHP's default 30 s is too tight for a file of the cap's size). */
    public const TIME_LIMIT_SECONDS = 120;

    public const FOOTER = "Ma'lumot uchun; rasmiy solishtirma dalolatnoma emas.";

    private const ROW_HEADER = ['ID', 'Sana va vaqt', 'Qator', 'Turi', 'Summa', 'Oldingi qoldiq', 'Keyingi qoldiq', 'Buyurtma', 'Hisob-faktura', "Pul yechish so'rovi", 'Izoh'];

    public function __construct(
        private readonly StatementQuery $query,
    ) {}

    public function rowsTotal(StatementResult $result, bool $admin): int
    {
        return $result->rowsCount(StatementAccount::WALLET, $admin) + $result->rowsCount(StatementAccount::DEBT, $admin);
    }

    public static function maxRows(StatementFormat $format): int
    {
        return $format === StatementFormat::XLSX ? self::MAX_ROWS_XLSX : self::MAX_ROWS;
    }

    public static function filename(StatementResult $result, StatementFormat $format): string
    {
        return "rizqim_akt_{$result->store['id']}_" . str_replace('-', '', $result->period['from']) . '_' . str_replace('-', '', $result->period['to']) . '.' . $format->value;
    }

    public function write(StatementResult $result, StatementFormat $format, string $path, bool $admin): void
    {
        $format === StatementFormat::XLSX ? $this->writeXlsx($result, $path, $admin) : $this->writeCsv($result, $path, $admin);
    }

    /**
     * The "Akt" table: the statement's figures as rows of text cells; the second value marks a heading row.
     *
     * @return list<array{0: list<string>, 1: bool}>
     */
    public function summaryTable(StatementResult $result, bool $admin): array
    {
        $data = $result->toArray($admin);
        $period = $data['period'];
        $store = $data['store'];
        $rows = [];
        $add = function (array $cells, bool $bold = false) use (&$rows): void {
            $rows[] = [array_map(fn ($cell) => (string) $cell, array_values($cells)), $bold];
        };

        $add(['RIZQIM — davr akti (pul hisoboti)'], true);
        $add(['Ovqatxona', $store['name'], '#' . $store['id']]);
        if ($store['legal_name'] !== null || $store['tax_number'] !== null) {
            $add(['Yuridik nomi / STIR', (string) $store['legal_name'], (string) $store['tax_number']]);
        }
        $add(['Davr', $period['from'] . ' — ' . $period['to'], $period['timezone']]);
        if ($period['is_open']) {
            $add(['Holati', 'Davr hali yopilmagan: yakuniy qoldiq — hozirgi qoldiq.']);
        }
        $add(['Tuzilgan vaqt', CarbonImmutable::parse($period['generated_at'])->setTimezone($period['timezone'])->format('Y-m-d H:i:s')]);
        $add([]);

        foreach (StatementAccount::cases() as $account) {
            $block = $data['accounts'][$account->value];
            $add([$account->label()], true);
            $add(['Qator', 'Summa', 'Yozuvlar soni'], true);
            $add(['Davr boshidagi qoldiq', $block['opening'], '']);
            foreach ($block['lines'] as $line) {
                $add([$line['label'], $line['amount'], $line['count']]);
            }
            $add(["Davrdagi o'zgarish", $block['movement'], $block['rows_count']]);
            $add(['Davr oxiridagi qoldiq', $block['closing'], ''], true);
            $add([]);
        }

        $add(['Xulosa'], true);
        $add(['Qator', 'Summa', "Sof qoldiqqa ta'siri"], true);
        foreach ($data['summary'] as $row) {
            $add([$row['label'], $row['amount'], $row['net_effect']]);
        }
        $add([]);
        $add(['Sof qoldiq (hamyon − qarz)'], true);
        $add(['Davr boshida', $data['net']['opening']]);
        $add(["O'zgarish", $data['net']['change']]);
        $add(['Davr oxirida', $data['net']['closing']], true);
        $add([]);

        $info = $data['info'];
        $add(["Ma'lumot uchun (hisob-kitobga kirmaydi)"], true);
        $add(['Yetkazilgan buyurtmalar', $info['delivered_count']]);
        $add(['Buyurtmalar summasi', $info['revenue']]);
        $add(['RIZQIM orqali qabul qilingan', $info['platform_collected']]);
        $add(["Ovqatxona o'zi qabul qilgan", $info['store_collected']]);
        foreach ($info['by_method'] as $method) {
            $add(["To'lov usuli: {$method['method']}", $method['amount'], $method['count']]);
        }
        $add(['Chegirmalar', $info['discounts']]);
        // Of a RIZQIM delivery the fee left the store again: the row "RIZQIM yetkazish xizmati" of the statement itself
        $served = array_filter(StatementLine::cases(), fn (StatementLine $line) => $line->isDeliveryService() && $result->lineCount($line) > 0) !== [];
        $add([$served ? 'Yetkazib berish haqi (RIZQIM yetkazganlari bilan birga)' : 'Yetkazib berish haqi', $info['delivery_fees']]);
        $add(['Qisman qaytarilgan', $info['partially_refunded']]);

        if ($admin) {
            $add([]);
            $add(["RIZQIM hisobidan: do'st taklifi bonuslari (ovqatxona puli emas)", $data['platform']['referral_bonus']['amount'], $data['platform']['referral_bonus']['count']]);
        }

        $add([]);
        $add([self::FOOTER]);

        return $rows;
    }

    /**
     * One account's ledger rows as text cells, oldest first.
     *
     * @return \Generator<int, list<string>>
     */
    public function ledgerRows(StatementResult $result, StatementAccount $account, bool $admin): \Generator
    {
        $lastId = $result->accounts[$account->value]['last_id'];
        if ($lastId === null) {
            return;
        }

        $timezone = $result->period['timezone'];
        foreach ($this->query->rows($account, (int) $result->store['id'], $result->bounds['start'], $result->accounts[$account->value]['after_id'], $lastId, $admin) as $row) {
            $line = StatementLine::ofRow($account, $row);
            if (!$admin && $line === StatementLine::PLATFORM_REFERRAL_BONUS) {
                continue;
            }

            $cells = [
                (string) $row->id,
                $row->created_at === null ? '' : CarbonImmutable::parse((string) $row->created_at, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i:s'),
                $line->label(),
                (string) $row->type,
                (string) $row->amount,
                (string) $row->balance_before,
                (string) $row->balance_after,
                (string) ($row->order_short_code ?? ''),
                (string) ($row->invoice_number ?? ''),
                $row->payout_request_id !== null ? (string) $row->payout_request_id : '',
                (string) (PayoutView::maskCardsIn($row->notes) ?? ''),
            ];
            if ($admin) {
                $cells[] = (string) ($row->performed_by_name ?? '');
            }

            yield $cells;
        }
    }

    /**
     * @return list<string>
     */
    private static function rowHeader(bool $admin): array
    {
        return $admin ? [...self::ROW_HEADER, 'Kim bajardi'] : self::ROW_HEADER;
    }

    private function writeXlsx(StatementResult $result, string $path, bool $admin): void
    {
        $bold = (new Style())->setFontBold();
        $writer = new Writer();
        $writer->openToFile($path);

        $writer->getCurrentSheet()->setName('Akt');
        foreach ($this->summaryTable($result, $admin) as [$cells, $heading]) {
            $writer->addRow(self::row($cells, $heading ? $bold : null));
        }

        foreach ([[StatementAccount::WALLET, 'Hamyon yozuvlari'], [StatementAccount::DEBT, 'Qarz yozuvlari']] as [$account, $name]) {
            $writer->addNewSheetAndMakeItCurrent()->setName($name);
            $writer->addRow(self::row(self::rowHeader($admin), $bold));
            foreach ($this->ledgerRows($result, $account, $admin) as $cells) {
                $writer->addRow(self::row($cells));
            }
        }

        $writer->close();
    }

    private function writeCsv(StatementResult $result, string $path, bool $admin): void
    {
        $out = fopen($path, 'w');
        if ($out === false) {
            throw new \RuntimeException('The statement file could not be opened for writing.');
        }

        try {
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($this->summaryTable($result, $admin) as [$cells]) {
                self::csv($out, $cells);
            }
            foreach ([[StatementAccount::WALLET, 'Hamyon yozuvlari'], [StatementAccount::DEBT, 'Qarz yozuvlari']] as [$account, $name]) {
                self::csv($out, []);
                self::csv($out, [$name]);
                self::csv($out, self::rowHeader($admin));
                foreach ($this->ledgerRows($result, $account, $admin) as $cells) {
                    self::csv($out, $cells);
                }
            }
        } finally {
            fclose($out);
        }
    }

    /**
     * @param  resource  $out
     * @param  list<string>  $cells
     */
    private static function csv($out, array $cells): void
    {
        fputcsv($out, array_map(self::csvCell(...), $cells), ',', '"', '');
    }

    /**
     * A spreadsheet reads a cell starting with = + - @ (or a tab / carriage return) as a formula: such a text gets a
     * leading apostrophe. A plain number ("-1500.00") is left alone: it is an amount, and must stay comparable.
     */
    public static function csvCell(string $value): string
    {
        if ($value === '' || preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    /**
     * Every cell a string cell: never Cell::fromValue, which turns "=..." into a formula.
     *
     * @param  list<string>  $cells
     */
    private static function row(array $cells, ?Style $style = null): Row
    {
        return new Row(array_map(fn (string $cell) => new StringCell($cell, null), $cells), $style);
    }
}
