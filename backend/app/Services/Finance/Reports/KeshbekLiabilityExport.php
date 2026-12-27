<?php

namespace App\Services\Finance\Reports;

use App\Support\Money;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The keshbek report (KeshbekLiabilityReport) as an Excel workbook: sheet "Keshbek" — the month's movements, the
 * reconciliation and the balances now —, and sheet "Kunlik" — the month's days of the daily series
 * (KeshbekDailySeries), one row per stored day (at most 31). Amounts are numbers (so'm, two decimals); texts are string cells, as in
 * MonthlyRevenueExport (no text is ever written as a formula).
 */
class KeshbekLiabilityExport
{
    /**
     * @param  array<string, mixed>  $report  KeshbekLiabilityReport::build()
     * @param  array<string, mixed>|null  $daily  KeshbekDailySeries::read() of the month: sheet "Kunlik" (T4 step 18)
     */
    public function write(array $report, string $path, ?array $daily = null): void
    {
        $bold = (new Style())->setFontBold();
        $number = fn (Money $amount) => $amount->toFloat();
        $line = fn (string $label, array $source) => self::row([$label, $number($source['amount']), (int) $source['count']]);
        $reconciliation = $report['reconciliation'];
        $outstanding = $report['outstanding'];

        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Keshbek');

        $writer->addRow(self::row(["Keshbek — {$report['period']} ({$report['timezone']})"], $bold));
        $writer->addRow(self::row([]));
        $writer->addRow(self::row(['Oy harakatlari', "So'm", 'Soni'], $bold));
        $writer->addRow($line('Berilgan bonuslar (RIZQIM)', $report['issued']));
        $writer->addRow($line('Qaytarib olingan bonuslar', $report['clawed_back']));
        $writer->addRow($line("Eski bonuslar (ovqatxona to'lagan)", $report['legacy_store_paid']));
        $writer->addRow($line('Buyurtmalarga ishlatilgan', $report['spent']));
        $writer->addRow($line('Qaytarishlarda balansga qaytgan', $report['returned']));
        // Phase 9 (account deletion): forfeited with erased accounts, less the debts written off; part of the movement
        $writer->addRow($line("Hisob o'chirilganda kuygan (qarzlar hisobdan chiqarilgani ayirilgan)", $report['erased']));
        // Owner decision A: off one account, onto another (net 0): not part of the month's movement
        $writer->addRow($line("Taklif hisobidan ko'chirilgan (jamiga ta'sir qilmaydi)", $report['transferred']));
        // T4 step 18: real money credited to stores for keshbek orders; information, not a balance movement
        // Gross: commission and refunds not taken off; wallet credit + debt payoff. Review K3: what refunds took back, beside it
        $writer->addRow($line("Restoranlarga to'langan (keshbek buyurtmalari, yalpi; harakatga kirmaydi)", $report['paid_to_stores']));
        $writer->addRow($line('Shundan qaytarib olingan (qaytarilgan buyurtmalar)', $report['reversed']));
        $writer->addRow(self::row([]));

        $writer->addRow(self::row(['Solishtirish', "So'm"], $bold));
        $writer->addRow(self::row(['Boshlang\'ich qoldiq (harakatlardan)', $number($reconciliation['opening'])]));
        $writer->addRow(self::row(['Oy harakati', $number($reconciliation['movement'])]));
        $writer->addRow(self::row(['Yakuniy qoldiq (harakatlardan)', $number($reconciliation['closing'])], $bold));
        $writer->addRow(self::row(['Oydan keyingi harakatlar', $number($reconciliation['after_period'])]));
        $writer->addRow(self::row(['Hozir kutilgan jami', $number($reconciliation['expected_now'])]));
        $writer->addRow(self::row(['Hozirgi balanslar jami', $number($reconciliation['live'])]));
        $writer->addRow(self::row(['Farq', $number($reconciliation['difference'])], $bold));
        $writer->addRow(self::row(["Keshbek to'lovi yozuvi yo'q buyurtmalar", (int) $report['unrecorded']['keshbek_orders_without_payment']]));
        $writer->addRow(self::row(["O'qib bo'lmagan to'lov qiymatlari", (int) $report['unrecorded']['invalid_payload_values']]));
        $writer->addRow(self::row([]));

        $writer->addRow(self::row(["Hozirgi holat ({$report['as_of']})", "So'm", 'Mijozlar'], $bold));
        $writer->addRow(self::row(["Mijozlar qo'lidagi keshbek (majburiyat)", $number($outstanding['positive']), (int) $outstanding['holders']]));
        $writer->addRow(self::row(['Manfiy balanslar (qarz)', $number($outstanding['negative']), (int) $outstanding['debtors']]));
        $writer->addRow(self::row(['Jami', $number($outstanding['net'])]));

        if ($daily !== null) {
            $sheet = $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName('Kunlik');
            $writer->addRow(self::row(['Kun', 'Balanslar jami (kun oxiri)', 'Balansi bor mijozlar', 'Berilgan', 'Qaytarib olingan', "Eski bonuslar (ovqatxona to'lagan)", 'Ishlatilgan', 'Balansga qaytgan', 'Tushuntirilmagan farq', 'Hisoblab chiqilgan', "Hisob o'chirilganda kuygan"], $bold));
            foreach ($daily['days'] as $day) {
                $writer->addRow(self::row([
                    $day['date'], $number($day['liability']), $day['holders'], $number($day['issued']), $number($day['clawed_back']), $number($day['legacy_store_paid']),
                    $number($day['redeemed']), $number($day['returned']), $day['unexplained'] === null ? null : $number($day['unexplained']), $day['backfilled'] ? 'ha' : "yo'q",
                    // The last column (added later): the sheets saved before keep their column order
                    $number($day['erased']),
                ]));
            }
        }

        $writer->close();
    }

    /**
     * @param  list<float|int|string|null>  $values
     */
    private static function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn (float|int|string|null $value): Cell => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value), $values), $style);
    }
}
