<?php

namespace App\Domain\Pos\Reports;

use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Billing\SoldOnce;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Menu\BatchYieldReport;
use App\Domain\Pos\Menu\WriteOffReason;
use App\Domain\Pos\Setup\PosModule;
use App\Domain\Pos\Setup\PosModules;
use App\Domain\Pos\Shifts\DrawerLedger;
use App\Models\Branch;
use App\Models\Store;
use App\Models\User;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * H wave (docs/H_DESIGN.md, section 6): the period for an accountant, as one Excel workbook (openspout, as
 * ChannelRevenueExport): "Kunlar" (the day report per branch and day), "Sotuv" (what was sold: dish, variant, MXIK,
 * with the totals block that adds up to the bills' total), "Chiqimlar" (cash taken out of the drawers), "Qozondan qancha chiqdi"
 * and "Hisobdan chiqarish" (only where a branch has the batches module) and "Ma'lumot" (store, period, limits).
 *
 * The day is the business day and the basis the shifts, as in the day report: a bill belongs to the shift it was paid
 * in. Texts are string cells (a dish or a note is typed by a person: never a formula), amounts are numbers. Read only.
 *
 * `build()` returns the figures (the same array every sheet is written from); `write()` writes the workbook.
 */
final class AccountingExport
{
    /** At most this many business days in one workbook. */
    public const MAX_DAYS = 93;

    public const DAY_HEADERS = ['Sana', 'Filial', 'Cheklar', 'Tushum', 'Naqd', 'Karta', 'QR', 'Nasiya', 'Zakladdan', 'Sertifikatdan', 'Qaytarish', 'Chegirma', 'Xizmat haqi', 'Onlayn tushum', "Kechikkan to'lov"];

    public const SALES_HEADERS = ['Filial', 'Taom', 'Turi', 'MXIK kodi', 'Qadoq kodi', 'Birlik', 'Miqdor', 'Summa', 'QQS stavkasi'];

    /**
     * Wave A1 (tannarx kartasi): three more columns of "Sotuv", only for a requester who may see costs (costs.view):
     * the recorded cost of the row's sold lines (order_item_costs), what is left, and cost / amount. They count the
     * lines with a recorded cost only (ProfitReport); a row with none has empty cells.
     */
    public const COST_HEADERS = ['Tannarx', 'Foyda', 'Tannarx ulushi (%)'];

    /** The line of "Cheklovlar" that goes with COST_HEADERS. */
    public const COST_LIMIT = "Tannarx, Foyda va Tannarx ulushi (%) — faqat sotuv paytida tannarxi yozilgan qatorlar bo'yicha (retsept kiritilgandan keyingi sotuvlar; chegirmadan oldin): qisman qamralgan qatorda ular Summaning shu qismiga tegishli, retseptsiz sotuvda bo'sh. To'liq hisobot va qamrov foizi: Hisobotlar → Foyda.";

    public const MOVEMENT_HEADERS = ['Sana', 'Vaqt', 'Filial', 'Z №', 'Turi', 'Kategoriya', 'Summa', 'Izoh', 'Kim kiritdi', 'Kim tasdiqladi', 'Kimga'];

    public const YIELD_HEADERS = ['Sana', 'Filial', 'Taom', 'Birlik', 'Sotildi', 'Hisobdan chiqarildi', 'Qoldi'];

    public const WRITEOFF_HEADERS = ['Sana', 'Filial', 'Taom', 'Miqdor', 'Birlik', 'Sabab', 'Kim'];

    /** The "Kunlar" row of the online orders that have no branch (a whole-store workbook). */
    public const NO_BRANCH = 'Filialsiz';

    /** Cash types that leave the drawer, by hand or by a till's own act, with the label the accountant reads. */
    private const MOVEMENT_TYPES = ['purchase' => 'Xarid', 'cash_out' => 'Chiqim', 'wage' => 'Ish haqi'];

    private const CATEGORIES = [
        'bazaar' => 'Bozorlik', 'meat' => "Go'sht", 'bread' => 'Non', 'supplies' => "Ta'minot", 'other' => 'Boshqa',
        'utilities' => 'Kommunal', 'daily_wage' => 'Kunlik ish haqi',
        'advance' => 'Avans', 'bonus' => 'Mukofot', 'payroll' => 'Ish haqi qaydnomasi', 'tips' => 'Choy puli',
        'order_refund' => 'Mijozga pul qaytarildi',
    ];

    /**
     * Wave T1: the fiscal fields of a sold line. The line's own snapshot (order_items.mxik_code, package_code,
     * vat_rate, written when the line is created) whenever the snapshot exists, i.e. mxik_code is not NULL: '' means the
     * dish was sold WITHOUT a code (shown as no code, never replaced by the dish's later code). NULL is a line from
     * before the snapshot existed: it takes the dish's current fields, as the workbook always showed.
     */
    private const SOLD_MXIK = "case when oi.mxik_code is null then p.mxik_code else nullif(oi.mxik_code, '') end";

    private const SOLD_PACKAGE = 'case when oi.mxik_code is not null then oi.package_code else p.package_code end';

    private const SOLD_VAT = 'case when oi.mxik_code is not null then oi.vat_rate else p.vat_rate end';

    public const LIMITS = [
        "Kun — savdo kuni (filialning kun boshi bo'yicha); asos — smenalar: tushum smena hisobotlari (Z) bilan bir xil.",
        "MXIK, qadoq kodi va QQS stavkasi — kod buyurtma vaqtidagi (sotuv qatoriga yozib qo'yiladi); chekdagi kod to'lov paytida olinadi, oraliqda o'zgartirilgan bo'lsa farq qilishi mumkin. Kod o'zgargan taom davr ichida ikki qatorda chiqadi. Kodsiz sotilgan qator kodsiz ko'rsatiladi; bu yozuv kiritilishidan oldingi qatorlarda — taomning bugungi qiymati.",
        "Chegirma schyot darajasida: taom qatoriga taqsimlanmagan, shuning uchun jami blokida alohida qator.",
        "Chiqimlar — faqat kassadan naqd chiqqani (xarid, chiqim, ish haqi), miqdorsiz; kartadan yoki o'tkazma bilan xarid tizimda yo'q. Restoran egasiga berilgan, inkassatsiya qilingan va kuryerlarga qaytarilgan pul ham shu varaqda, lekin xarajat emas: kategoriyasida yozilgan.",
        "Tushum — kassada olingan pul (qaytarishdan oldin): shu kunning smena hisobotlari (Z) yig'indisi; qaytarish alohida ustunda.",
        "Onlayn tushum — kassadan o'tmagan yetkazilgan buyurtmalar; Tushum ustuniga kirmaydi. Filiali yo'q onlayn buyurtmalar \"Filialsiz\" qatorida.",
        "Kechikkan to'lov — kassa internetsiz olgan, lekin serverga smenasi yopilgandan keyin yetib kelgan pul: kassaning keyingi smenasi kunida ko'rsatiladi, Tushum, Naqd va Karta ustunlariga kirmaydi (o'sha smenaning kutilgan naqdiga ham). Kunning umumiy daromadi = Tushum + Onlayn tushum + Kechikkan to'lov.",
        "«Qozondan qancha chiqdi» va «Hisobdan chiqarish» varaqlari faqat qozon bo'yicha sotadigan filiallar uchun.",
        "Ustunlar buxgalter namunasi kelgach o'zgarishi mumkin (1C formati hali noma'lum).",
    ];

    /**
     * @return array{
     *     store: array{name: string, tin: string|null, timezone: string},
     *     period: array{from: string, to: string, days: int},
     *     branches: list<array{id: int, name: string}>,
     *     days: list<array<string, mixed>>,
     *     sales: array{rows: list<array<string, mixed>>, totals: array<string, mixed>},
     *     movements: array{rows: list<array<string, mixed>>, by_category: list<array<string, mixed>>},
     *     yield: list<array<string, mixed>>,
     *     write_offs: list<array<string, mixed>>,
     *     has_batches: bool,
     *     with_costs: bool,
     *     generated_at: string,
     * }
     *
     * @param  bool  $withCosts  the requester may see costs (costs.view): "Sotuv" gets COST_HEADERS
     */
    public function build(Store $store, ?Branch $branch, string $from, string $to, bool $withCosts = false): array
    {
        $zone = StoreTimezone::of($store);
        $branches = Branch::query()->where('store_id', $store->id)
            ->when($branch !== null, fn ($query) => $query->where('id', $branch?->id))
            ->orderBy('id')->get();
        $names = $branches->pluck('name', 'id')->map(fn ($name) => (string) $name)->all();

        $shifts = $branches->isEmpty() ? collect() : DB::table('pos_shifts')
            ->where('store_id', $store->id)
            ->whereIn('branch_id', $branches->pluck('id')->all())
            ->whereBetween('business_date', [$from, $to])
            ->get(['id', 'branch_id', 'business_date', 'z_number']);
        $shiftIds = $shifts->pluck('id')->map(fn ($id) => (int) $id)->all();

        $modules = app(PosModules::class);
        $batchBranches = $branches->filter(fn (Branch $each) => $modules->enabled($each, PosModule::BATCHES))->values();

        return [
            'store' => ['name' => (string) $store->name, 'tin' => $store->tin !== null ? (string) $store->tin : null, 'timezone' => $zone],
            'period' => ['from' => $from, 'to' => $to, 'days' => (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1],
            'branches' => $branches->map(fn (Branch $each) => ['id' => (int) $each->id, 'name' => (string) $each->name])->all(),
            'days' => $this->days($store, array_values($branches->all()), $from, $to, $branch === null),
            'sales' => $this->sales($store, $shiftIds, $names, $withCosts),
            'movements' => $this->movements($store, $shifts->keyBy('id')->all(), $names, $zone),
            'yield' => $this->yield($batchBranches->all(), $names, $from, $to),
            'write_offs' => $this->writeOffs($store, $batchBranches->all(), $names, $from, $to),
            'has_batches' => $batchBranches->isNotEmpty(),
            'with_costs' => $withCosts,
            'generated_at' => CarbonImmutable::now($zone)->format('Y-m-d H:i'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  build()
     */
    public function write(array $data, string $path): void
    {
        $bold = (new Style())->setFontBold();
        $writer = new Writer();
        $writer->openToFile($path);

        // Kunlar
        $writer->getCurrentSheet()->setName('Kunlar');
        $writer->addRow(self::row(self::DAY_HEADERS, $bold));
        foreach ($data['days'] as $day) {
            $writer->addRow(self::row([
                $day['date'], $day['branch'], (int) $day['bills'], self::number($day['revenue']), self::number($day['cash']),
                self::number($day['card']), self::number($day['qr']), self::number($day['account']), self::number($day['prepayment']),
                self::number($day['voucher']), self::number($day['refunded']), self::number($day['discount']),
                self::number($day['service_charge']), self::number($day['online']), self::number($day['late']),
            ]));
        }

        // Sotuv
        $writer->addNewSheetAndMakeItCurrent()->setName('Sotuv');
        $withCosts = (bool) ($data['with_costs'] ?? false);
        $writer->addRow(self::row($withCosts ? [...self::SALES_HEADERS, ...self::COST_HEADERS] : self::SALES_HEADERS, $bold));
        foreach ($data['sales']['rows'] as $row) {
            $writer->addRow(self::row([
                $row['branch'], $row['product'], $row['variant'], $row['mxik_code'], $row['package_code'], $row['unit'],
                (float) $row['quantity'], self::number($row['amount']), $row['vat_rate'],
                ...($withCosts ? [
                    $row['cost'] !== null ? self::number($row['cost']) : '',
                    $row['profit'] !== null ? self::number($row['profit']) : '',
                    $row['food_cost_percent'] !== null ? (float) $row['food_cost_percent'] : '',
                ] : []),
            ]));
        }
        $writer->addRow(self::row([]));
        foreach ($data['sales']['totals']['lines'] as [$label, $amount, $isTotal]) {
            $writer->addRow(self::row([$label, '', '', '', '', '', '', self::number($amount)], $isTotal ? $bold : null));
        }

        // Chiqimlar
        $writer->addNewSheetAndMakeItCurrent()->setName('Chiqimlar');
        $writer->addRow(self::row(self::MOVEMENT_HEADERS, $bold));
        foreach ($data['movements']['rows'] as $row) {
            $writer->addRow(self::row([
                $row['date'], $row['time'], $row['branch'], $row['z_number'], $row['type_label'], $row['category_label'],
                self::number($row['amount']), $row['note'], $row['entered_by'], $row['approved_by'], $row['employee'],
            ]));
        }
        $writer->addRow(self::row([]));
        $writer->addRow(self::row(['Kategoriya bo\'yicha jami'], $bold));
        foreach ($data['movements']['by_category'] as $row) {
            $writer->addRow(self::row(['', '', '', '', $row['type_label'], $row['category_label'], self::number($row['amount'])]));
        }

        if ($data['has_batches']) {
            $writer->addNewSheetAndMakeItCurrent()->setName('Qozondan qancha chiqdi');
            $writer->addRow(self::row(self::YIELD_HEADERS, $bold));
            foreach ($data['yield'] as $row) {
                $writer->addRow(self::row([
                    $row['date'], $row['branch'], $row['product'], $row['unit'], (float) $row['sold'],
                    (float) $row['written_off'], $row['left'] === null ? '' : (float) $row['left'],
                ]));
            }

            $writer->addNewSheetAndMakeItCurrent()->setName('Hisobdan chiqarish');
            $writer->addRow(self::row(self::WRITEOFF_HEADERS, $bold));
            foreach ($data['write_offs'] as $row) {
                $writer->addRow(self::row([$row['date'], $row['branch'], $row['product'], (float) $row['quantity'], $row['unit'], $row['reason'], $row['by']]));
            }
        }

        // Ma'lumot
        $writer->addNewSheetAndMakeItCurrent()->setName("Ma'lumot");
        $writer->addRow(self::row(["Restoran", $data['store']['name']]));
        $writer->addRow(self::row(['STIR', (string) $data['store']['tin']]));
        $writer->addRow(self::row(['Davr', "{$data['period']['from']} — {$data['period']['to']} ({$data['period']['days']} kun)"]));
        $writer->addRow(self::row(['Filial', implode(', ', array_column($data['branches'], 'name'))]));
        $writer->addRow(self::row(['Vaqt mintaqasi', $data['store']['timezone']]));
        $writer->addRow(self::row(['Yaratilgan', $data['generated_at']]));
        $writer->addRow(self::row([]));
        $writer->addRow(self::row(['Cheklovlar'], $bold));
        foreach (($data['with_costs'] ?? false) ? [...self::LIMITS, self::COST_LIMIT] : self::LIMITS as $limit) {
            $writer->addRow(self::row([$limit]));
        }

        $writer->close();
    }

    /**
     * The day report per branch and business day: DayReport::days(), the figures of DayReport::summary() for every day
     * of the period from one read of its shifts (the one source of a day's money: the sum of its shifts' Z reports).
     * A day a branch did not trade (no bills, no money, no online orders) has no row. In a whole-store workbook the
     * online orders without a branch are a row of their own ("Filialsiz"), so the online column adds up to the day
     * reports' online part.
     *
     * @param  list<Branch>  $branches
     * @return list<array<string, mixed>>
     */
    private function days(Store $store, array $branches, string $from, string $to, bool $wholeStore): array
    {
        $names = [];
        foreach ($branches as $branch) {
            $names[(int) $branch->id] = (string) $branch->name;
        }

        $rows = [];
        foreach (app(DayReport::class)->days($store, $branches, $from, $to, $wholeStore) as $day) {
            $tenders = array_column($day['by_tender'], 'amount', 'tender');

            $row = [
                'date' => $day['business_date'],
                'branch' => $day['branch_id'] !== null ? ($names[$day['branch_id']] ?? '') : self::NO_BRANCH,
                'bills' => (int) $day['sales']['bills'],
                'revenue' => $day['sales']['received'],
                'cash' => $tenders['cash'] ?? '0.00',
                'card' => $tenders['card'] ?? '0.00',
                'qr' => $tenders['qr'] ?? '0.00',
                'account' => $tenders['account'] ?? '0.00',
                'prepayment' => $tenders['prepayment'] ?? '0.00',
                'voucher' => $tenders['voucher'] ?? '0.00',
                'refunded' => $day['sales']['refunded'],
                'discount' => $day['discounts']['amount'],
                'service_charge' => $day['sales']['service_charge'],
                'online' => $day['online']['revenue'],
                // Wave X round 2: money of an earlier, closed shift adopted by a shift of this day (not in "Tushum")
                'late' => $day['late_payments']['amount'],
            ];

            if ($row['bills'] > 0 || !Money::of($row['revenue'])->isZero() || !Money::of($row['refunded'])->isZero() || !Money::of($row['online'])->isZero() || !Money::of($row['late'])->isZero()) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * What was sold: the paid bills' (and those that wait only for their receipt: CoveredOrders::sold) lines by branch, dish, variant and MXIK (as sold: SOLD_MXIK), and the totals block
     * that ends in the bills' total.
     *
     * With $withCosts each row also has `cost`, `profit` and `food_cost_percent` (strings; null when none of the
     * row's lines has a recorded cost), from order_item_costs through its primary key: the cost of the lines with
     * the status `costed`, a line billed in parts by its share; profit = the amount of those lines - their cost.
     *
     * @param  list<int>  $shiftIds
     * @param  array<int, string>  $names
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    private function sales(Store $store, array $shiftIds, array $names, bool $withCosts = false): array
    {
        $rows = [];
        $lineSum = Money::zero();
        $bills = null;
        if ($shiftIds !== []) {
            $lines = DB::table('order_bill_items as bi')
                ->join('order_bills as b', 'b.id', '=', 'bi.bill_id')
                ->join('order_items as oi', 'oi.id', '=', 'bi.order_item_id')
                ->leftJoin('product_variants as pv', 'pv.id', '=', 'oi.product_variant_id')
                ->leftJoin('products as p', 'p.id', '=', 'pv.product_id')
                ->where('b.store_id', $store->id)
                ->tap(fn ($query) => CoveredOrders::sold($query, 'b'))
                ->whereIn('b.shift_id', $shiftIds)
                // The parts of a combo are zero-priced kitchen lines: the combo line carries the money
                ->whereNull('oi.combo_parent_id')
                ->groupBy('b.branch_id', 'oi.product_variant_id', 'oi.product_name', 'oi.variant_name', 'oi.unit')
                ->groupByRaw(self::SOLD_MXIK . ', ' . self::SOLD_PACKAGE . ', ' . self::SOLD_VAT)
                ->orderBy('b.branch_id')->orderBy('oi.product_name')->orderBy('oi.variant_name')->orderBy('oi.product_variant_id')
                ->orderByRaw(self::SOLD_MXIK . ' nulls last, ' . self::SOLD_PACKAGE . ' nulls last, ' . self::SOLD_VAT . ' nulls last')
                ->selectRaw('b.branch_id, oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, '
                    . self::SOLD_MXIK . ' as mxik_code, ' . self::SOLD_PACKAGE . ' as package_code, ' . self::SOLD_VAT . ' as vat_rate, '
                    . 'sum(bi.quantity) as quantity, sum(bi.amount) as amount')
                ->when($withCosts, fn ($query) => $query
                    // Paid again after an earlier bill was given back: the receipt is here, the cost is on the day it was sold
                    ->leftJoinSub(SoldOnce::lines((int) $store->id), 'again', 'again.bill_item_id', '=', 'bi.id')
                    ->leftJoin('order_item_costs as c', fn ($join) => $join->on('c.order_item_id', '=', 'oi.id')->where('c.store_id', '=', $store->id)
                        ->whereRaw(SoldOnce::SOLD))
                    ->selectRaw(sprintf(ProfitReport::COSTED_AMOUNT, SoldOnce::AMOUNT) . ' as costed_amount, ' . sprintf(ProfitReport::COST_SHARE, SoldOnce::QUANTITY) . " as cost, count(*) filter (where c.status = 'costed') as costed_lines"))
                ->get();

            foreach ($lines as $line) {
                $amount = Money::of($line->amount);
                $lineSum = $lineSum->plus($amount);
                $rows[] = [
                    'branch' => $names[(int) $line->branch_id] ?? '',
                    'product' => (string) $line->product_name,
                    'variant' => (string) ($line->variant_name ?? ''),
                    'mxik_code' => (string) ($line->mxik_code ?? ''),
                    'package_code' => (string) ($line->package_code ?? ''),
                    'unit' => (string) ($line->unit ?? ''),
                    'quantity' => rtrim(rtrim((string) $line->quantity, '0'), '.'),
                    'amount' => $amount->toString(),
                    'vat_rate' => $line->vat_rate !== null ? (string) $line->vat_rate : '',
                ];
                if ($withCosts) {
                    $costed = (int) $line->costed_lines > 0;
                    $sums = ['revenue' => $amount, 'costed_revenue' => Money::of($line->costed_amount), 'cost' => Money::of($line->cost)];
                    $figures = ProfitReport::figures($sums);
                    $rows[array_key_last($rows)] += [
                        'cost' => $costed ? $figures['cost'] : null,
                        'profit' => $costed ? $figures['profit'] : null,
                        'food_cost_percent' => $costed ? $figures['food_cost_percent'] : null,
                    ];
                }
            }

            $bills = DB::table('order_bills')
                ->where('store_id', $store->id)->tap(CoveredOrders::sold(...))->whereIn('shift_id', $shiftIds)
                ->selectRaw('count(*) as bills, coalesce(sum(subtotal), 0) as subtotal, coalesce(sum(discount), 0) as discount, coalesce(sum(service_charge_amount), 0) as service_charge, coalesce(sum(room_fee_amount + min_spend_topup_amount), 0) as room, coalesce(sum(place_fee_amount), 0) as place_fee, coalesce(sum(packaging_amount), 0) as packaging, coalesce(sum(banquet_amount), 0) as banquet, coalesce(sum(total), 0) as total')
                ->first();
        }

        $subtotal = Money::of($bills->subtotal ?? 0);
        $totals = [
            'bills' => (int) ($bills->bills ?? 0),
            'items' => $subtotal->toString(),
            'discount' => Money::of($bills->discount ?? 0)->toString(),
            'service_charge' => Money::of($bills->service_charge ?? 0)->toString(),
            'room' => Money::of($bills->room ?? 0)->toString(),
            'place_fee' => Money::of($bills->place_fee ?? 0)->toString(),
            'packaging' => Money::of($bills->packaging ?? 0)->toString(),
            'banquet' => Money::of($bills->banquet ?? 0)->toString(),
            // The same number as the day reports' `sales.bills_total` added up
            'total' => Money::of($bills->total ?? 0)->toString(),
        ];

        // "Taomlar jami" is the sum of the rows above; what the bills' subtotal has beyond them (a line the bill kept
        // but the order no longer shows) is its own line: never lose money, and never count it twice. The lines of
        // the block add up to "Jami"
        $rest = $subtotal->minus($lineSum);
        $lines = [['Taomlar jami', $rest->isZero() ? $totals['items'] : $lineSum->toString(), false]];
        if (!$rest->isZero()) {
            $lines[] = ['Qatorlarda ko\'rsatilmagan', $rest->toString(), false];
        }
        $lines[] = ['Chegirmalar', Money::of($totals['discount'])->negated()->toString(), false];
        $lines[] = ['Xizmat haqi', $totals['service_charge'], false];
        $lines[] = ['Xona puli', $totals['room'], false];
        $lines[] = ['Joy puli', $totals['place_fee'], false];
        $lines[] = ['Qadoq', $totals['packaging'], false];
        $lines[] = ['Banket', $totals['banquet'], false];
        $lines[] = ['Jami', $totals['total'], true];
        $totals['lines'] = $lines;

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * Cash that left the drawers (purchases, cash out, wages) of the shifts of the period, and the totals by category.
     *
     * @param  array<int, object>  $shifts  the period's shifts by id
     * @param  array<int, string>  $names
     * @return array{rows: list<array<string, mixed>>, by_category: list<array<string, mixed>>}
     */
    private function movements(Store $store, array $shifts, array $names, string $zone): array
    {
        if ($shifts === []) {
            return ['rows' => [], 'by_category' => []];
        }

        $movements = DB::table('cash_movements')
            ->where('store_id', $store->id)
            ->whereIn('shift_id', array_keys($shifts))
            ->whereIn('type', array_keys(self::MOVEMENT_TYPES))
            ->orderBy('created_at')->orderBy('id')
            ->get(['shift_id', 'type', 'category', 'amount', 'note', 'user_id', 'approved_by', 'employee_id', 'created_at']);

        $users = User::query()->whereIn('id', $movements->pluck('user_id')->merge($movements->pluck('approved_by'))->merge($movements->pluck('employee_id'))->filter()->unique()->values()->all())
            ->pluck('name', 'id');

        $rows = [];
        $totals = [];
        foreach ($movements as $movement) {
            $shift = $shifts[(int) $movement->shift_id];
            $at = CarbonImmutable::parse((string) $movement->created_at, 'UTC')->setTimezone($zone);
            $type = (string) $movement->type;
            $category = (string) ($movement->category ?? '');
            $rows[] = [
                'date' => (string) $shift->business_date,
                'time' => $at->format('H:i'),
                'branch' => $names[(int) $shift->branch_id] ?? '',
                'z_number' => $shift->z_number !== null ? (int) $shift->z_number : '',
                'type' => $type,
                'type_label' => self::MOVEMENT_TYPES[$type] ?? $type,
                'category' => $category,
                'category_label' => self::categoryLabel($type, $category),
                'amount' => Money::of($movement->amount)->toString(),
                'note' => (string) ($movement->note ?? ''),
                'entered_by' => (string) ($users[$movement->user_id] ?? ''),
                'approved_by' => (string) ($users[$movement->approved_by] ?? ''),
                'employee' => (string) ($users[$movement->employee_id] ?? ''),
            ];
            // What the store did not spend stands after its expenses
            $key = (DrawerLedger::handedOver($type, $category) === null ? '0' : '1') . '|' . $type . '|' . $category;
            $totals[$key] = ($totals[$key] ?? Money::zero())->plus($movement->amount);
        }

        ksort($totals);
        $byCategory = [];
        foreach ($totals as $key => $amount) {
            [, $type, $category] = explode('|', $key, 3);
            $byCategory[] = [
                'type' => $type, 'type_label' => self::MOVEMENT_TYPES[$type] ?? $type,
                'category' => $category, 'category_label' => self::categoryLabel($type, $category),
                'amount' => $amount->toString(),
            ];
        }

        return ['rows' => $rows, 'by_category' => $byCategory];
    }

    /** Money the store did not spend is said so, in the words of the day report. */
    private static function categoryLabel(string $type, string $category): string
    {
        return DrawerLedger::handedOver($type, $category) ?? self::CATEGORIES[$category] ?? $category;
    }

    /**
     * What came out of the kazans per business day and dish (BatchYieldReport), for the branches that have batches. The
     * number written when a pot was opened is a guess and is not reported; `left` only of the pots still open.
     *
     * @param  list<Branch>  $branches
     * @param  array<int, string>  $names
     * @return list<array<string, mixed>>
     */
    private function yield(array $branches, array $names, string $from, string $to): array
    {
        $rows = [];
        foreach ($branches as $branch) {
            $report = app(BatchYieldReport::class)->build($branch, $from, $to);
            $left = [];
            foreach ($report['batches'] as $pot) {
                if ($pot['is_open']) {
                    $key = "{$pot['business_date']}|{$pot['product_id']}|{$pot['unit']}";
                    $left[$key] = ($left[$key] ?? Quantity::zero())->plus($pot['left']);
                }
            }
            foreach (array_reverse($report['days']) as $day) {
                $rows[] = [
                    'date' => (string) $day['business_date'],
                    'branch' => $names[(int) $branch->id] ?? '',
                    'product' => (string) $day['product_name'],
                    'unit' => (string) $day['unit'],
                    'sold' => $day['sold'],
                    'written_off' => $day['written_off'],
                    'left' => ($left["{$day['business_date']}|{$day['product_id']}|{$day['unit']}"] ?? null)?->toNumber(),
                ];
            }
        }

        return $rows;
    }

    /**
     * Every write-off of the period with its dish, reason and who wrote it off (BatchYieldReport only sums them by reason).
     *
     * @param  list<Branch>  $branches
     * @param  array<int, string>  $names
     * @return list<array<string, mixed>>
     */
    private function writeOffs(Store $store, array $branches, array $names, string $from, string $to): array
    {
        if ($branches === []) {
            return [];
        }

        $rows = DB::table('menu_batch_writeoffs as w')
            ->join('products as p', 'p.id', '=', 'w.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'w.written_off_by')
            ->where('w.store_id', $store->id)
            ->whereIn('w.branch_id', array_map(fn (Branch $branch) => (int) $branch->id, $branches))
            ->whereBetween('w.business_date', [$from, $to])
            ->orderBy('w.business_date')->orderBy('w.branch_id')->orderBy('w.id')
            ->get(['w.business_date', 'w.branch_id', 'p.name as product', 'w.quantity', 'w.unit', 'w.reason', 'u.name as by']);

        return $rows->map(fn ($row) => [
            'date' => (string) $row->business_date,
            'branch' => $names[(int) $row->branch_id] ?? '',
            'product' => (string) $row->product,
            'quantity' => rtrim(rtrim((string) $row->quantity, '0'), '.'),
            'unit' => (string) $row->unit,
            'reason' => WriteOffReason::tryFrom((string) $row->reason)?->label() ?? (string) $row->reason,
            'by' => (string) ($row->by ?? ''),
        ])->all();
    }

    /** An amount as the number of a cell. */
    private static function number(mixed $amount): float
    {
        return Money::of((string) $amount)->toFloat();
    }

    /**
     * @param  list<float|int|string|null>  $values
     */
    private static function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn (float|int|string|null $value): Cell => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value), $values), $style);
    }
}
