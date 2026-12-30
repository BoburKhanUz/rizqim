<?php

namespace App\Services\Finance\Reports\Statement;

/**
 * T2: the summary rows of the statement (docs/ANALYTICS_PLAN.md 4.5), from the store's point of view: a positive
 * amount is in the store's favour (its net position — wallet minus debt — goes up).
 *
 * Each row is the wallet lines it gathers minus the debt lines it gathers (signed ledger sums, no absolute values), so
 * the rows add up to the change of the net position exactly. PAYOUT_NETTING is a transfer between the two accounts
 * (the wallet goes down and the debt goes down by the same amount): it is shown as what the payout paid off the debt,
 * and its effect on the net position is the difference of its two sides, 0 unless a payout's rows fall on both sides
 * of the period's boundary.
 */
enum StatementSummaryRow: string
{
    case COLLECTED_BY_PLATFORM = 'collected_by_platform';
    case DELIVERY_SERVICE = 'delivery_service';
    case COMMISSION = 'commission';
    case COMMISSION_RETURNED = 'commission_returned';
    case REFUND_CLAWBACK = 'refund_clawback';
    case REFERRAL_LEGACY = 'referral_legacy';
    case SUBSCRIPTIONS = 'subscriptions';
    case SUBSCRIPTION_VOIDS = 'subscription_voids';
    case STORE_TOPUPS = 'store_topups';
    case PAYOUT_NETTING = 'payout_netting';
    case PAYOUTS = 'payouts';
    case ADJUSTMENTS = 'adjustments';

    /**
     * The account lines the row gathers. Every line a statement shows belongs to exactly one row
     * (StatementLineTest proves it).
     *
     * @return list<StatementLine>
     */
    public function lines(): array
    {
        return match ($this) {
            self::COLLECTED_BY_PLATFORM => [StatementLine::WALLET_COLLECTED, StatementLine::DEBT_COLLECTED_NETTING],
            self::DELIVERY_SERVICE => [StatementLine::WALLET_DELIVERY_SERVICE, StatementLine::DEBT_DELIVERY_SERVICE, StatementLine::DEBT_DELIVERY_SERVICE_RETURNED],
            self::COMMISSION => [StatementLine::WALLET_COMMISSION, StatementLine::DEBT_COMMISSION],
            self::COMMISSION_RETURNED => [StatementLine::WALLET_COMMISSION_RETURNED, StatementLine::DEBT_COMMISSION_RETURNED],
            self::REFUND_CLAWBACK => [StatementLine::WALLET_REFUND_CLAWBACK, StatementLine::DEBT_REFUND_CLAWBACK],
            self::REFERRAL_LEGACY => [StatementLine::DEBT_REFERRAL_LEGACY],
            self::SUBSCRIPTIONS => [StatementLine::DEBT_SUBSCRIPTIONS],
            self::SUBSCRIPTION_VOIDS => [StatementLine::DEBT_SUBSCRIPTION_VOIDS],
            self::STORE_TOPUPS => [StatementLine::DEBT_STORE_TOPUPS],
            self::PAYOUT_NETTING => [StatementLine::WALLET_PAYOUT_NETTING, StatementLine::DEBT_PAYOUT_NETTING],
            self::PAYOUTS => [StatementLine::WALLET_PAYOUTS],
            self::ADJUSTMENTS => [StatementLine::WALLET_ADJUSTMENTS, StatementLine::DEBT_ADJUSTMENTS],
        };
    }

    /** A transfer between the store's two accounts: shown, but (its two sides in one period) no change of the net position. */
    public function isTransfer(): bool
    {
        return $this === self::PAYOUT_NETTING;
    }

    public function label(): string
    {
        return match ($this) {
            self::COLLECTED_BY_PLATFORM => 'RIZQIM orqali kelgan pul (Click, Payme, Paylov, keshbek)',
            self::DELIVERY_SERVICE => 'RIZQIM yetkazish xizmati',
            self::COMMISSION => 'Komissiya',
            self::COMMISSION_RETURNED => 'Qaytarilgan komissiya',
            self::REFUND_CLAWBACK => 'Qaytarishda restorandan qaytarib olingan pul',
            self::REFERRAL_LEGACY => "Do'st taklifi bonusi (eski: restoran to'lagan)",
            self::SUBSCRIPTIONS => 'Obuna hisob-fakturalari',
            self::SUBSCRIPTION_VOIDS => 'Bekor qilingan obuna hisob-fakturalari',
            self::STORE_TOPUPS => "Restoran o'zi to'lagan (to'ldirish)",
            self::PAYOUT_NETTING => "Pul yechishdan ushlangan qarz (hamyondan qarzga o'tkazma)",
            self::PAYOUTS => "Restoranga o'tkazilgan pul",
            self::ADJUSTMENTS => "Qo'lda tuzatishlar",
        };
    }
}
