<?php

namespace App\Domain\Pos\Reports;

use App\Domain\Pos\Reports\DayStory\DayStoryText;
use App\Domain\Pos\Shifts\DrawerLedger;
use App\Domain\Pos\Shifts\OpeningCheck;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Wave H (docs/H_DESIGN.md 4): the day report (DayReport::build()) as the owner's nightly Telegram message.
 *
 * Plain text, sent without parse_mode (a dish or a name with `*` or `_` would break Markdown), as the Z message
 * (ShiftOwnerSummary). Zero lines are left out. Telegram takes 4096 characters: past SOFT_LIMIT the lists shrink —
 * waiters first, then dishes, then the branch and till rows ("va yana N ta") — and the text never exceeds HARD_LIMIT.
 *
 * No personal data of customers: no name, phone, debtor or refund reason is in the report at all. Staff names are
 * (cashier, waiter), as in the Z message.
 */
final class DayReportText
{
    public const SOFT_LIMIT = 3500;

    public const HARD_LIMIT = 4096;

    public const WEEKDAYS = [1 => 'dushanba', 'seshanba', 'chorshanba', 'payshanba', 'juma', 'shanba', 'yakshanba'];

    private const TENDERS = ['cash' => 'Naqd', 'card' => 'Karta', 'qr' => 'QR', 'prepayment' => 'Zakladdan', 'account' => 'Nasiya', 'voucher' => 'Sertifikatdan'];

    private const CATEGORIES = [
        'purchase|bazaar' => 'bozorlik', 'purchase|meat' => "go'sht", 'purchase|bread' => 'non', 'purchase|supplies' => "xo'jalik mollari", 'purchase|other' => 'boshqa xarid',
        'cash_out|supplies' => "xo'jalik mollari", 'cash_out|utilities' => 'kommunal', 'cash_out|other' => 'boshqa',
        'cash_out|order_refund' => 'mijozga qaytarildi',
    ];

    /**
     * @param  array<string, mixed>  $report  DayReport::build()
     * @param  string|null  $branch  the branch's name when the message is about one branch of several
     * @param  array<string, mixed>|null  $story  the day explained in takings (DayStory::SHAPE); null: nothing of it is said
     * @param  bool  $reasons  false: only what it is compared with (the reasons go out with the profit)
     */
    public function render(array $report, ?string $branch = null, ?array $story = null, bool $reasons = true): string
    {
        $text = '';
        foreach ([[10, 10, null, 10], [5, 10, null, 10], [5, 5, null, 10], [5, 5, 5, 5], [3, 3, 3, 3], [0, 0, 0, 0]] as [$waiters, $products, $branches, $shifts]) {
            $text = $this->compose($report, $branch, $waiters, $products, $branches, $shifts, $story, $reasons);
            if (mb_strlen($text) <= self::SOFT_LIMIT) {
                return $text;
            }
        }

        return mb_strlen($text) <= self::HARD_LIMIT ? $text : mb_substr($text, 0, self::HARD_LIMIT - 1) . '…';
    }

    /**
     * A day without a sale, the day after one with sales (a second empty day in a row is not sent at all).
     *
     * @param  array<string, mixed>  $report
     */
    public function empty(array $report, ?string $branch = null): string
    {
        return implode("\n", [$this->heading($report), $this->storeLine($report, $branch), "Bugun savdo bo'lmadi."]);
    }

    /**
     * The one correction after a report was sent: bills that arrived later (offline sales, a shift closed afterwards).
     *
     * @param  array{bills?: int, net?: string, refunded?: string}  $sent  the totals kept when the report was sent
     * @param  array{bills: int, net: string, refunded: string}  $now  DayReport::totals() as of now
     */
    public function correction(string $businessDate, string $storeName, array $sent, array $now): string
    {
        $date = CarbonImmutable::parse($businessDate, 'UTC')->format('d.m');
        $added = (int) $now['bills'] - (int) ($sent['bills'] ?? 0);
        // With refunds on either side the figure compared is the takings after refunds, and it says so
        $refunds = Money::of($now['refunded'])->isPositive() || Money::of($sent['refunded'] ?? 0)->isPositive();
        $what = $added > 0 ? "{$added} ta chek qo'shildi" : ($added < 0 ? abs($added) . ' ta chek kamaydi' : "raqamlar o'zgardi");

        return "Tuzatish: {$date} hisoboti yuborilgandan keyin {$what}: "
            . ($refunds ? 'sof tushum (qaytarishdan keyin) ' : 'tushum ')
            . self::plain($sent['net'] ?? 0) . ' → ' . self::som($now['net']) . "\n" . self::clip($storeName, 80);
    }

    /**
     * 14380000.00 as "14 380 000 so'm" (whole so'm, half up; no float).
     */
    public static function som(mixed $amount): string
    {
        return self::plain($amount) . " so'm";
    }

    /**
     * 14380000.00 as "14 380 000".
     */
    public static function plain(mixed $amount): string
    {
        $money = Money::of(is_numeric($amount) ? (string) $amount : 0);
        $whole = explode('.', $money->abs()->roundTo(0)->toString())[0];
        $grouped = ltrim((string) preg_replace('/(\d)(?=(\d{3})+$)/', '$1 ', $whole));

        return ($money->isNegative() && $whole !== '0' ? '−' : '') . $grouped;
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>|null  $story
     */
    private function compose(array $report, ?string $branch, int $waiterLimit, int $productLimit, ?int $branchLimit, int $shiftLimit, ?array $story, bool $reasons): string
    {
        $sales = $report['sales'];
        $date = CarbonImmutable::parse((string) $report['business_date'], 'UTC');
        $weekday = self::WEEKDAYS[$date->dayOfWeekIso];
        $hasTill = $report['shifts'] !== [];
        // Not of "Tushum", which also holds the service charge and other fees
        $compared = DayStoryText::comparison($story, 'taomlar tushumi ');

        $lines = [$this->heading($report), $this->storeLine($report, $branch)];

        if ($hasTill) {
            $lines[] = 'Tushum: ' . self::som($sales['received']);
            $day = $report['compare']['previous_day']['percent'] ?? null;
            $week = $report['compare']['previous_week']['percent'] ?? null;
            // The same weekday is said once: in so'm when the day is finished ($compared), else in percent
            if ($compared !== null && $day !== null) {
                $lines[] = '  kechagiga nisbatan ' . self::percent($day);
            } elseif ($compared === null && ($day !== null || $week !== null)) {
                $lines[] = '  kechagiga nisbatan ' . self::percent($day) . ", o'tgan {$weekday}ga " . self::percent($week);
            }
            if ($compared !== null) {
                $lines[] = "  {$compared}";
            }
            $lines[] = 'Cheklar: ' . (int) $sales['bills'] . ' ta' . ((int) $sales['bills'] > 0 ? ", o'rtacha chek " . self::som($sales['average_bill']) : '');
        }
        if (!$hasTill && $compared !== null) {
            $lines[] = 'T' . mb_substr($compared, 1);
        }
        $why = $reasons ? DayStoryText::reasons($story) : [];
        if ($why !== []) {
            array_push($lines, '', ...$why);
        }
        if ($hasTill || $why !== []) {
            $lines[] = '';
        }

        if ($hasTill) {
            $tenders = [];
            foreach ($report['by_tender'] as $row) {
                if (Money::of($row['amount'])->isPositive()) {
                    $tenders[] = (self::TENDERS[$row['tender']] ?? $row['tender']) . ' ' . self::plain($row['amount']);
                }
            }
            if ($tenders !== []) {
                $lines[] = implode(' · ', $tenders);
            }
        }

        if ((int) $report['online']['orders'] > 0) {
            $lines[] = 'Onlayn (RIZQIM): ' . (int) $report['online']['orders'] . ' ta buyurtma, ' . self::som($report['online']['revenue']);
        }
        // Wave X round 2: money of an earlier, closed shift that reached the server after its Z and was adopted by a
        // shift of this day: this day's revenue, outside "Tushum" (a report kept before it has no such key)
        $late = (int) ($report['late_payments']['count'] ?? 0);
        if ($late > 0) {
            $lines[] = "Kechikkan to'lovlar: {$late} ta, " . self::som($report['late_payments']['amount'] ?? 0) . ' (oldingi smenada olingan, tushumga qo\'shimcha)';
        }
        if ($hasTill && ((int) $report['online']['orders'] > 0 || $late > 0)) {
            $lines[] = 'Jami (' . implode(' + ', array_filter(['kassa', (int) $report['online']['orders'] > 0 ? 'onlayn' : null, $late > 0 ? 'kechikkan' : null])) . '): ' . self::som($report['grand_total']);
        }
        if ((int) $report['refunds']['count'] > 0) {
            $lines[] = 'Qaytarish: ' . (int) $report['refunds']['count'] . ' ta, ' . self::plain($report['refunds']['amount']);
            // Review L (LH 4): of them, for bills of earlier shifts (a report kept before it has no such key)
            if ((int) ($report['refunds']['late']['count'] ?? 0) > 0) {
                $lines[] = '  Shundan oldingi sotuvlar uchun: ' . (int) $report['refunds']['late']['count'] . ' ta, ' . self::plain($report['refunds']['late']['amount'] ?? 0);
                foreach (array_slice((array) ($report['refunds']['late']['items'] ?? []), 0, 10) as $item) {
                    $lines[] = '    ' . \App\Domain\Pos\Billing\LateRefundLines::text($item, self::som(...));
                }
            }
        }
        if ((int) $report['discounts']['count'] > 0) {
            $offline = (int) $report['discounts']['offline']['count'];
            // Round 2: of them, bills closed on a 100% discount (in "Cheklar" and the average, with no takings)
            $free = (int) ($report['discounts']['complimentary']['count'] ?? 0);
            $lines[] = 'Chegirma: ' . (int) $report['discounts']['count'] . ' ta, ' . self::plain($report['discounts']['amount'])
                . ($offline > 0 ? " (internetsiz: {$offline} ta, " . self::plain($report['discounts']['offline']['amount']) . ')' : '')
                . ($free > 0 ? " (100% bepul: {$free} ta, " . self::plain($report['discounts']['complimentary']['amount'] ?? 0) . ')' : '');
        }
        if ((int) $report['voids']['count'] > 0) {
            $lines[] = "O'chirilgan taomlar: " . (int) $report['voids']['count'] . ' ta, ' . self::plain($report['voids']['amount']);
        }
        // Wave L (finding 6): debts returned and booking advances: money of the day outside "Tushum"
        array_push($lines, ...ShiftOwnerSummary::advances($report['repayments'], $report['deposits'], self::som(...), self::plain(...)));
        if ((int) $report['unassigned_payments']['count'] > 0) {
            $lines[] = "Smenaga tushmagan to'lovlar: " . (int) $report['unassigned_payments']['count'] . ' ta, ' . self::som($report['unassigned_payments']['amount']) . ' (menejer tekshirsin)';
        }

        // Wave L (finding 6): the drawers of the day, to be added up by hand. K2: cash given back to a courier is no
        // expense (the store owed it), nor is the money handed to the owner or collected
        if ($hasTill) {
            $tills = (int) $report['cash']['tills'];
            $handedOn = count($report['shifts']) > $tills;
            $start = $tills > 1 ? " ({$tills} kassa" . ($handedOn ? ', birinchi smenalari' : '') . ' jami)' : ($handedOn ? ' (kunning birinchi smenasi)' : '');
            array_push(
                $lines,
                '',
                'Naqd pul hisobi',
                'Smena boshida' . $start . ': ' . self::plain($report['cash']['drawer']['opening']),
            );
            // Wave L (finding 9): shifts opened with another sum than was counted at their drawer's last close
            $differing = array_values(array_filter($report['shifts'], fn (array $row) => OpeningCheck::differs($row['opening_check'] ?? null)));
            foreach (array_slice($differing, 0, 5) as $row) {
                $lines[] = '  ⚠️ Smena boshidagi farq (' . self::clip((string) ($row['device_name'] ?? 'kassa'), 30) . '): ' . OpeningCheck::difference($row['opening_check']) . ', ' . self::clip(OpeningCheck::why($row['opening_check']), 120);
            }
            if (count($differing) > 5) {
                $lines[] = '  va yana ' . (count($differing) - 5) . ' ta smenada farq bor';
            }
            array_push(
                $lines,
                ...DrawerLedger::lines($report['cash']['drawer'], self::plain(...), ['expenses' => $this->categories(array_values(array_filter($report['cash']['by_category'], fn (array $row) => !self::isHandedOver($row))))]),
            );
            $lines[] = "Kassada bo'lishi kerak: " . self::som($report['cash']['drawer']['expected']);
        }

        $products = array_slice($report['top_products'], 0, $productLimit);
        if ($products !== []) {
            $lines[] = '';
            $lines[] = "Eng ko'p sotilgan:";
            foreach ($products as $index => $row) {
                $quantity = is_int($row['quantity']) ? $row['quantity'] . ' ta' : rtrim(rtrim(number_format((float) $row['quantity'], 3, '.', ''), '0'), '.');
                $lines[] = '  ' . ($index + 1) . '. ' . self::clip((string) $row['name'], 40) . " — {$quantity}, " . self::plain($row['revenue']);
            }
        }

        $branches = array_values(array_filter($report['branches'], fn (array $row) => Money::of($row['received'])->isPositive() || (int) $row['bills'] > 0 || (int) $row['online_orders'] > 0));
        if (count($report['branches']) > 1 && $branches !== [] && $branchLimit !== 0) {
            $shown = $branchLimit === null ? $branches : array_slice($branches, 0, $branchLimit);
            $lines[] = 'Filiallar: ' . implode(' · ', array_map(
                fn (array $row) => self::clip((string) $row['name'], 30) . ' ' . self::plain($row['received']) . ' (' . (int) $row['bills'] . ' chek)',
                $shown,
            )) . (count($branches) > count($shown) ? ' va yana ' . (count($branches) - count($shown)) . ' ta' : '');
        }

        $staff = [];
        $shifts = array_values(array_filter($report['shifts'], fn (array $row) => Money::of($row['received'])->isPositive()));
        foreach (array_slice($shifts, 0, $shiftLimit) as $row) {
            $staff[] = '  ' . self::clip((string) ($row['opened_by'] ?? 'Kassir'), 30) . ' (' . self::clip((string) ($row['device_name'] ?? 'kassa'), 30) . '): ' . self::plain($row['received']);
        }
        if (count($shifts) > $shiftLimit && $shiftLimit > 0) {
            $staff[] = '  va yana ' . (count($shifts) - $shiftLimit) . ' ta kassa';
        }
        $waiters = array_values(array_filter($report['by_waiter'], fn (array $row) => $row['waiter_id'] !== null && Money::of($row['amount'])->isPositive()));
        foreach (array_slice($waiters, 0, $waiterLimit) as $row) {
            $staff[] = '  ' . self::clip((string) ($row['name'] ?? 'Ofitsiant'), 30) . ' (ofitsiant): ' . self::plain($row['amount'])
                . (Money::of($row['service_charge'])->isPositive() ? ', xizmat haqi ' . self::plain($row['service_charge']) : '');
        }
        if (count($waiters) > $waiterLimit && $waiterLimit > 0) {
            $staff[] = '  va yana ' . (count($waiters) - $waiterLimit) . ' ta ofitsiant';
        }
        if ($staff !== []) {
            $lines[] = 'Xodimlar:';
            array_push($lines, ...$staff);
        }

        $open = array_values(array_filter($report['shifts'], fn (array $row) => $row['status'] === 'open'));
        if ($open !== []) {
            $named = array_map(
                fn (array $row) => implode(', ', array_filter([count($report['branches']) > 1 ? self::clip((string) $row['branch_name'], 30) : null, self::clip((string) ($row['device_name'] ?? 'kassa'), 30)])),
                array_slice($open, 0, 3),
            );
            $lines[] = '';
            $lines[] = 'Smena hali ochiq: ' . implode('; ', $named) . (count($open) > 3 ? ' va yana ' . (count($open) - 3) . ' ta' : '') . ' — raqamlar yakuniy emas.';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function heading(array $report): string
    {
        $date = CarbonImmutable::parse((string) $report['business_date'], 'UTC');

        return 'Kunlik hisobot — ' . $date->format('d.m.Y') . ', ' . self::WEEKDAYS[$date->dayOfWeekIso];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function storeLine(array $report, ?string $branch): string
    {
        $name = self::clip((string) ($report['store']['name'] ?? ''), 80);
        if ($branch !== null) {
            return $name . ' — ' . self::clip($branch, 60);
        }

        return $name . (count($report['branches']) > 1 ? ' (' . count($report['branches']) . ' filial)' : '');
    }

    /**
     * @param  array{type: string, category: string|null, amount: string}  $row
     */
    private static function isHandedOver(array $row): bool
    {
        return DrawerLedger::handedOver($row['type'], $row['category']) !== null;
    }

    /**
     * " (bozorlik 1 500 000, ish haqi 460 000)": the biggest four, every wage as one "ish haqi".
     *
     * @param  list<array{type: string, category: string|null, amount: string}>  $rows
     */
    private function categories(array $rows): string
    {
        $sums = [];
        foreach ($rows as $row) {
            $label = $row['type'] === 'wage' ? 'ish haqi' : (self::CATEGORIES[$row['type'] . '|' . $row['category']] ?? 'boshqa');
            $sums[$label] = ($sums[$label] ?? Money::zero())->plus($row['amount']);
        }
        uasort($sums, fn (Money $a, Money $b) => $b->compareTo($a));
        $parts = [];
        foreach (array_slice($sums, 0, 4, true) as $label => $sum) {
            $parts[] = $label . ' ' . self::plain($sum->toString());
        }

        return $parts === [] ? '' : ' (' . implode(', ', $parts) . ')';
    }

    private static function percent(?int $percent): string
    {
        return $percent === null ? '—' : ($percent > 0 ? '+' : ($percent < 0 ? '−' : '')) . abs($percent) . '%';
    }

    /**
     * One line, at most $length characters.
     */
    public static function clip(string $text, int $length): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
    }
}
