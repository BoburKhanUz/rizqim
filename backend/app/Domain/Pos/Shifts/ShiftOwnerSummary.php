<?php

namespace App\Domain\Pos\Shifts;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Order;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\Store;
use App\Models\User;
use App\Services\Telegram\TelegramMessenger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The owner's Telegram messages about a till (POS_SPEC 2.3, 2.10, 2.13): the short Z summary (takings by tender,
 * refunds, discounts, voids, expenses and the cash difference) and every refund. Sent like the other owner alerts: to
 * the store's admin chat, else to each owner with Telegram; after commit and queued (TelegramMessenger), so a Telegram
 * outage never fails the close or the refund.
 */
final class ShiftOwnerSummary
{
    public function __construct(
        private readonly TelegramMessenger $telegram,
    ) {}

    /**
     * @param  array<string, mixed>  $report  ShiftReport::build() at closing
     */
    public function send(PosShift $shift, array $report): void
    {
        $this->notify((int) $shift->store_id, $this->text($shift, $report));
    }

    /**
     * A refund within the shift (POS_SPEC 2.10: the owner hears about every refund).
     */
    public function refund(PosRefund $refund, User $actor, ?int $approvedBy): void
    {
        $uzs = number_format(Money::of($refund->amount)->toFloat(), 0, '.', ' ') . " so'm";
        $order = Order::find($refund->order_id);
        $approver = $approvedBy !== null ? User::find($approvedBy) : null;
        $methods = ['cash' => 'naqd', 'card' => 'karta', 'qr' => 'QR', 'prepayment' => 'zakladga', 'account' => 'nasiyadan', 'voucher' => 'sertifikatga'];

        $this->notify((int) $refund->store_id, implode("\n", array_filter([
            "Pul qaytarildi: {$uzs} (" . ($methods[$refund->method] ?? $refund->method) . ')',
            $order !== null ? "Buyurtma {$order->short_code}" . ($order->queue_number ? " (navbat {$order->queue_number})" : '') : null,
            "Sabab: {$refund->reason}",
            "Kassir: {$actor->name}" . ($approver !== null ? ", tasdiqladi: {$approver->name}" : ''),
        ])));
    }

    /**
     * To the store's admin chat, else to each owner with Telegram; after the change commits; never fails the caller.
     */
    private function notify(int $storeId, string $text): void
    {
        DB::afterCommit(function () use ($storeId, $text) {
            try {
                if (!$this->telegram->isConfigured()) {
                    return;
                }

                $store = Store::find($storeId);
                if ($store === null) {
                    return;
                }

                $chatIds = filled($store->telegram_admin_chat_id)
                    ? [(string) $store->telegram_admin_chat_id]
                    : User::where('store_id', $store->id)->where('role', UserRole::OWNER->value)->get()
                        ->filter(fn (User $owner) => $owner->hasTelegram())
                        ->map(fn (User $owner) => (string) $owner->telegram_id)->values()->all();

                foreach ($chatIds as $chatId) {
                    $this->telegram->sendMessage($chatId, $text);
                }
            } catch (Throwable $e) {
                Log::error("Failed to send the POS shift alert of store {$storeId}: {$e->getMessage()}");
            }
        });
    }

    /**
     * The lines of debts returned and of booking advances (the Z message and the nightly report): their own money,
     * outside "Tushum". Nothing taken, no line.
     *
     * @param  mixed  $repayments  {count, amount, cash}
     * @param  mixed  $deposits  {taken: {count, amount, cash}, refunded: {count, amount, cash}}
     * @param  callable(mixed): string  $uzs
     * @param  callable(mixed): string  $plain
     * @return list<string>
     */
    public static function advances(mixed $repayments, mixed $deposits, callable $uzs, callable $plain): array
    {
        $lines = [];
        if ((int) ($repayments['count'] ?? 0) > 0) {
            $lines[] = 'Qarz qaytarildi: ' . (int) $repayments['count'] . ' ta, ' . $uzs($repayments['amount'] ?? 0) . ' (naqd ' . $plain($repayments['cash'] ?? 0) . '; tushum emas)';
        }
        if ((int) ($deposits['taken']['count'] ?? 0) > 0 || (int) ($deposits['refunded']['count'] ?? 0) > 0) {
            $lines[] = 'Bron zakladlari: olindi ' . $uzs($deposits['taken']['amount'] ?? 0) . ' (naqd ' . $plain($deposits['taken']['cash'] ?? 0) . '; tushum emas)'
                . ((int) ($deposits['refunded']['count'] ?? 0) > 0 ? ', qaytarildi ' . $plain($deposits['refunded']['amount'] ?? 0) : '');
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function text(PosShift $shift, array $report): string
    {
        $uzs = fn (mixed $amount) => number_format(Money::of(is_numeric($amount) ? (string) $amount : 0)->toFloat(), 0, '.', ' ') . " so'm";
        $branch = Branch::find($shift->branch_id);
        $tenders = ['cash' => 'Naqd', 'card' => 'Karta', 'qr' => 'QR', 'prepayment' => 'Zakladdan', 'account' => 'Nasiya', 'voucher' => 'Sertifikatdan'];

        $lines = [
            "Z-hisobot #{$shift->z_number}" . ($shift->force_closed ? ' (majburan yopildi)' : ''),
            ($branch->name ?? '') . ', savdo kuni ' . $shift->business_date->format('d.m.Y'),
            '',
            'Tushum: ' . $uzs($report['sales']['received'] ?? 0) . ' (' . (int) ($report['sales']['bills'] ?? 0) . ' ta schyot)',
        ];
        foreach ($report['by_tender'] ?? [] as $row) {
            if (Money::of($row['amount'])->isPositive()) {
                $lines[] = '  ' . ($tenders[$row['tender']] ?? $row['tender']) . ': ' . $uzs($row['amount']);
            }
        }
        // Review L: of the takings, the money of online pickup orders paid at the till
        if ((int) ($report['online_orders']['count'] ?? 0) > 0) {
            $lines[] = 'Onlayn buyurtma puli: ' . $uzs($report['online_orders']['amount'] ?? 0) . ' (' . (int) $report['online_orders']['count'] . ' ta, naqd ' . $uzs($report['online_orders']['cash'] ?? 0) . '; tushum ichida)';
        }
        // Delivery stage 1: what the staff who carried orders themselves were given at the door; the drawer knows nothing of it
        foreach (array_filter((array) ($report['self_delivery_cash'] ?? []), is_array(...)) as $row) {
            $lines[] = 'Yetkazishdan naqd: ' . ($row['name'] ?? 'Xodim') . ', ' . $uzs($row['amount'] ?? 0) . ' (' . (int) ($row['count'] ?? 0) . ' ta; kassa hisobida emas)';
        }
        // Wave X round 2: money taken offline in an earlier, closed shift that reached the server after its Z (not in
        // the takings above and not in this shift's expected cash; revenue of this business day)
        if ((int) ($report['late_payments']['count'] ?? 0) > 0) {
            // Wave L: the cash tips given with it
            $lateTips = isset($report['late_payments']['tips']) ? ', naqd choy puli ' . $uzs($report['late_payments']['tips']) : '';
            $lines[] = "Kechikkan to'lovlar: " . (int) $report['late_payments']['count'] . ' ta, ' . $uzs($report['late_payments']['amount'] ?? 0)
                . ' (oldingi smenada olingan, naqd ' . $uzs($report['late_payments']['cash'] ?? 0) . $lateTips . '; bu smena kassasiga kirmaydi)';
        }
        // Review L (LH 3): payments moved to another type; their receipts were registered with the old one
        if ((int) ($report['tender_changes']['count'] ?? 0) > 0) {
            $lines[] = "To'lov turi o'zgartirilgan: " . (int) $report['tender_changes']['count'] . ' ta, ' . $uzs($report['tender_changes']['amount'] ?? 0) . ' (cheklarni hisobchi ko\'rsin)';
        }
        // Money taken (it is in the takings above) whose receipt is missing; it comes later and changes nothing here
        if ((int) ($report['unreceipted']['sales']['count'] ?? 0) > 0) {
            $lines[] = 'Cheki chiqmagan sotuvlar: ' . (int) $report['unreceipted']['sales']['count'] . ' ta, ' . $uzs($report['unreceipted']['sales']['amount'] ?? 0);
        }
        if ((int) ($report['manual_receipts']['count'] ?? 0) > 0) {
            $lines[] = "Cheki boshqa kassada chiqarilgan (qo'lda belgilangan): " . (int) $report['manual_receipts']['count'] . ' ta, ' . $uzs($report['manual_receipts']['amount'] ?? 0);
        }
        $lines[] = 'Qaytarish: ' . $uzs($report['refunds']['amount'] ?? 0);
        if ((int) ($report['unreceipted']['refunds']['count'] ?? 0) > 0) {
            $lines[] = '  Cheki chiqmagan qaytarishlar: ' . (int) $report['unreceipted']['refunds']['count'] . ' ta, ' . $uzs($report['unreceipted']['refunds']['amount'] ?? 0);
        }
        if ((int) ($report['refunded_without_receipt']['count'] ?? 0) > 0) {
            $lines[] = '  Chek chiqmasdan qaytarilgan: ' . (int) $report['refunded_without_receipt']['count'] . ' ta, ' . $uzs($report['refunded_without_receipt']['amount'] ?? 0);
        }
        // Wave X (audit au1 F3): refunds of an earlier shift's payments recorded on this one, and QR refunds the
        // provider has not answered yet (a warning: the Z is never held up for them)
        if ((int) ($report['refunds']['late']['count'] ?? 0) > 0) {
            $lines[] = '  Shundan oldingi sotuvlar uchun: ' . (int) $report['refunds']['late']['count'] . ' ta, ' . $uzs($report['refunds']['late']['amount'] ?? 0);
            // Review L (LH 4): which bills, and when they were sold (a Z kept before it has no `items`)
            foreach (array_slice(array_filter((array) ($report['refunds']['late']['items'] ?? []), is_array(...)), 0, 10) as $item) {
                $lines[] = '    ' . \App\Domain\Pos\Billing\LateRefundLines::text($item, $uzs);
            }
        }
        if ((int) ($report['refunds']['pending_qr']['count'] ?? 0) > 0) {
            $lines[] = '  ⚠️ Javobsiz QR qaytarish: ' . (int) $report['refunds']['pending_qr']['count'] . ' ta, ' . $uzs($report['refunds']['pending_qr']['amount'] ?? 0) . ' (holat tekshirilmoqda)';
        }
        $lines[] = 'Chegirma: ' . $uzs($report['discounts']['amount'] ?? 0);
        // Wave M5 S2: the discounts given without internet, on their own line
        if ((int) ($report['discounts']['offline']['count'] ?? 0) > 0) {
            $lines[] = '  Internetsiz chegirma: ' . (int) $report['discounts']['offline']['count'] . ' ta, ' . $uzs($report['discounts']['offline']['amount'] ?? 0);
        }
        // Wave X (audit au3 M2): bills closed on a 100% discount (no payment, no receipt)
        if ((int) ($report['discounts']['complimentary']['count'] ?? 0) > 0) {
            $lines[] = '  100% chegirma (bepul): ' . (int) $report['discounts']['complimentary']['count'] . ' ta, ' . $uzs($report['discounts']['complimentary']['amount'] ?? 0);
        }
        $lines[] = "O'chirilgan taomlar: " . (int) ($report['voids']['count'] ?? 0) . ' ta, ' . $uzs($report['voids']['amount'] ?? 0);
        // Wave L (finding 6): debts returned and booking advances are money of the day, but not its takings
        array_push($lines, ...self::advances($report['credit']['repayments'] ?? [], $report['deposits'] ?? [], $uzs, $uzs));
        // P6-22: tips on their own line (not revenue, not on the receipts)
        if (Money::of(is_numeric($report['tips']['amount'] ?? null) ? (string) $report['tips']['amount'] : 0)->isPositive()) {
            $lines[] = 'Choy puli: ' . $uzs($report['tips']['amount']) . ' (naqd ' . $uzs($report['cash']['tips'] ?? 0) . ', berildi ' . $uzs($report['cash']['tip_payouts'] ?? 0) . ')';
        }
        // P6-43: gift certificates sold (an advance, not in the takings) and spent on bills
        $sold = $report['vouchers']['sold']['amount'] ?? 0;
        if (Money::of(is_numeric($sold) ? (string) $sold : 0)->isPositive() || (int) ($report['vouchers']['redeemed']['count'] ?? 0) > 0) {
            $lines[] = 'Sertifikat: sotildi ' . $uzs($sold) . ', ishlatildi ' . $uzs($report['vouchers']['redeemed']['amount'] ?? 0);
        }
        // P6-53: banquet advances taken (not in the takings) and refunds of cancelled events
        $banquet = $report['banquets']['taken']['amount'] ?? 0;
        if (Money::of(is_numeric($banquet) ? (string) $banquet : 0)->isPositive() || (int) ($report['banquets']['refunded']['count'] ?? 0) > 0) {
            $lines[] = 'Tadbir zakladlari: ' . $uzs($banquet) . ', qaytarildi ' . $uzs($report['banquets']['refunded']['amount'] ?? 0);
        }
        // Wave L (finding 6): the drawer, to be added up by hand. K2: cash given back to a courier is no expense (the
        // store owed it), nor is the money handed to the owner or collected
        $drawer = DrawerLedger::of($report);
        array_push($lines, '', 'Naqd pul hisobi', 'Smena boshida: ' . $uzs($drawer['opening']->toString()));
        // Wave L (finding 9): the shift opened with another sum than was counted at the last close
        $opening = $report['cash']['opening_check'] ?? null;
        if (OpeningCheck::differs($opening)) {
            $lines[] = '  ⚠️ Oldingi yopishda ' . $uzs($opening['previous_close'] ?? 0) . ' sanalgan edi, smena boshida farq ' . OpeningCheck::difference($opening) . ': ' . OpeningCheck::why($opening);
        }
        array_push($lines, ...DrawerLedger::lines($drawer, $uzs, always: ['expenses']));
        $lines[] = 'Kutilgan naqd: ' . $uzs($shift->expected_cash) . ', sanaldi: ' . $uzs($shift->counted_cash);
        $difference = Money::of($shift->difference);
        $lines[] = 'Farq: ' . ($difference->isNegative() ? '-' : ($difference->isPositive() ? '+' : '')) . $uzs($difference->abs()->toString());
        // P6-16: the bank terminal's day total against the card money of the shift
        $bank = \App\Models\BankTerminalReport::forShift($shift);
        if ($bank !== null) {
            $bankDifference = Money::of($bank->difference);
            $lines[] = 'Bank terminali: ' . $uzs($bank->bank_total) . ', Rizqim (karta): ' . $uzs($bank->rizqim_total)
                . ', farq ' . ($bankDifference->isNegative() ? '-' : ($bankDifference->isPositive() ? '+' : '')) . $uzs($bankDifference->abs()->toString())
                . ($bank->over_threshold ? ' (!)' : '')
                . ($bank->shared ? ' (umumiy terminal, kunlik)' : '');
        }
        if ($shift->force_closed && filled($shift->close_note)) {
            $lines[] = 'Sabab: ' . $shift->close_note;
        }

        return implode("\n", $lines);
    }
}
