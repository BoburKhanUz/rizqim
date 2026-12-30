<?php

namespace App\Services\Finance\Reports\Statement;

use App\Enums\StoreTransactionType;
use App\Services\Finance\LedgerService;
use App\Services\Finance\Payouts\PayoutService;

/**
 * T2 (docs/BILLING.md "Davr akti"): the lines of a store's money statement. Every ledger row falls in exactly one
 * line; classify() is the only place that decides which (the SQL only groups rows by the features it reads). A line's
 * amount is the signed sum of its rows in the ledger's own sign (wallet: + = wallet up; debt: + = debt up).
 *
 * OTHER is the net for whatever no writer produces (an unknown type, a type on the wrong account, a refund or a
 * subscription row of amount 0): a statement with such a row refuses itself. PLATFORM_REFERRAL_BONUS never moves the
 * store's money (the platform's own cost) and is shown to the RIZQIM team only.
 */
enum StatementLine: string
{
    case WALLET_COLLECTED = 'wallet_collected';
    case WALLET_DELIVERY_SERVICE = 'wallet_delivery_service';
    case WALLET_COMMISSION = 'wallet_commission';
    case WALLET_COMMISSION_RETURNED = 'wallet_commission_returned';
    case WALLET_REFUND_CLAWBACK = 'wallet_refund_clawback';
    case WALLET_PAYOUT_NETTING = 'wallet_payout_netting';
    case WALLET_PAYOUTS = 'wallet_payouts';
    case WALLET_ADJUSTMENTS = 'wallet_adjustments';
    case DEBT_DELIVERY_SERVICE = 'debt_delivery_service';
    case DEBT_DELIVERY_SERVICE_RETURNED = 'debt_delivery_service_returned';
    case DEBT_COMMISSION = 'debt_commission';
    case DEBT_REFERRAL_LEGACY = 'debt_referral_legacy';
    case DEBT_COMMISSION_RETURNED = 'debt_commission_returned';
    case DEBT_REFUND_CLAWBACK = 'debt_refund_clawback';
    case DEBT_COLLECTED_NETTING = 'debt_collected_netting';
    case DEBT_PAYOUT_NETTING = 'debt_payout_netting';
    case DEBT_STORE_TOPUPS = 'debt_store_topups';
    case DEBT_SUBSCRIPTIONS = 'debt_subscriptions';
    case DEBT_SUBSCRIPTION_VOIDS = 'debt_subscription_voids';
    case DEBT_ADJUSTMENTS = 'debt_adjustments';
    case PLATFORM_REFERRAL_BONUS = 'platform_referral_bonus';
    case OTHER = 'other';

    /**
     * A payout's rows carry reference_id "payout:{id}" (PayoutService::complete), and keep it when the payout request
     * itself is deleted (payout_request_id is then set to null).
     */
    public const PAYOUT_REFERENCE_PREFIX = 'payout:';

    /**
     * The line of a ledger row, from the features the statement reads. First match wins.
     *
     * @param  string  $type  the row's `type` as stored (may be a value no enum case has)
     * @param  int  $sign  the sign of `amount`: -1, 0 or 1
     * @param  bool  $hasOrder  `order_id` is set, or (the order row was deleted) `notes` carries LedgerService::ORDER_PAYMENT_NOTE
     * @param  bool  $hasPayout  `payout_request_id` is set, or `reference_id` begins with PAYOUT_REFERENCE_PREFIX
     * @param  bool  $referralNote  `notes` begins with LedgerService::REFERRAL_NOTE (a legacy store-paid reward)
     * @param  bool  $nettedNote  the netted part of a payout: by the payout request's `netted_amount` where it tells
     *                            (StatementQuery::features), else `notes` ends with PayoutService::NETTED_NOTE
     */
    public static function classify(StatementAccount $account, string $type, int $sign, bool $hasOrder, bool $hasPayout, bool $referralNote, bool $nettedNote): self
    {
        $type = StoreTransactionType::tryFrom($type);
        if ($type === null) {
            return self::OTHER;
        }

        if ($account === StatementAccount::WALLET) {
            return match ($type) {
                StoreTransactionType::SETTLEMENT => self::WALLET_COLLECTED,
                StoreTransactionType::COMMISSION => self::WALLET_COMMISSION,
                StoreTransactionType::REFUND => match (true) {
                    $sign > 0 => self::WALLET_COMMISSION_RETURNED,
                    $sign < 0 => self::WALLET_REFUND_CLAWBACK,
                    default => self::OTHER,
                },
                StoreTransactionType::PAYOUT => $nettedNote ? self::WALLET_PAYOUT_NETTING : self::WALLET_PAYOUTS,
                StoreTransactionType::ADJUSTMENT => self::WALLET_ADJUSTMENTS,
                StoreTransactionType::DELIVERY_SERVICE => $sign < 0 ? self::WALLET_DELIVERY_SERVICE : self::OTHER,
                // No writer books these on the wallet
                StoreTransactionType::TOPUP, StoreTransactionType::SUBSCRIPTION, StoreTransactionType::REFERRAL_BONUS => self::OTHER,
            };
        }

        return match ($type) {
            StoreTransactionType::COMMISSION => $referralNote ? self::DEBT_REFERRAL_LEGACY : self::DEBT_COMMISSION,
            StoreTransactionType::REFUND => match (true) {
                $sign < 0 => self::DEBT_COMMISSION_RETURNED,
                $sign > 0 => self::DEBT_REFUND_CLAWBACK,
                default => self::OTHER,
            },
            StoreTransactionType::TOPUP => match (true) {
                $hasOrder => self::DEBT_COLLECTED_NETTING,
                $hasPayout => self::DEBT_PAYOUT_NETTING,
                default => self::DEBT_STORE_TOPUPS,
            },
            StoreTransactionType::SUBSCRIPTION => match (true) {
                $sign > 0 => self::DEBT_SUBSCRIPTIONS,
                $sign < 0 => self::DEBT_SUBSCRIPTION_VOIDS,
                default => self::OTHER,
            },
            StoreTransactionType::ADJUSTMENT => self::DEBT_ADJUSTMENTS,
            StoreTransactionType::DELIVERY_SERVICE => match (true) {
                $sign > 0 => self::DEBT_DELIVERY_SERVICE,
                $sign < 0 => self::DEBT_DELIVERY_SERVICE_RETURNED,
                default => self::OTHER,
            },
            StoreTransactionType::REFERRAL_BONUS => self::PLATFORM_REFERRAL_BONUS,
            // No writer books these on the debt
            StoreTransactionType::SETTLEMENT, StoreTransactionType::PAYOUT => self::OTHER,
        };
    }

    /**
     * classify() for one ledger row as the database returns it (the export's row lists). A row read by
     * StatementQuery::rows() carries the features (`f_order`, `f_payout`, `f_ref`, `f_net`) computed by the very SQL
     * the figures use; a bare ledger row is read by the same rules, the netted part of a payout by its note.
     *
     * @param  object{type: mixed, amount: mixed, order_id: mixed, payout_request_id: mixed, reference_id: mixed, notes: mixed}  $row
     */
    public static function ofRow(StatementAccount $account, object $row): self
    {
        $notes = $row->notes === null ? '' : (string) $row->notes;
        $sign = \App\Support\Money::of((string) $row->amount)->compareTo('0');

        if (isset($row->f_order, $row->f_payout, $row->f_ref, $row->f_net)) {
            return self::classify($account, (string) $row->type, $sign, (bool) $row->f_order, (bool) $row->f_payout, (bool) $row->f_ref, (bool) $row->f_net);
        }

        return self::classify(
            $account,
            (string) $row->type,
            $sign,
            $row->order_id !== null || self::isOrderPaymentNote($notes),
            $row->payout_request_id !== null || ($row->reference_id !== null && str_starts_with((string) $row->reference_id, self::PAYOUT_REFERENCE_PREFIX)),
            self::isReferralNote($notes),
            self::isNettedNote($notes),
        );
    }

    /** The SQL LIKE pattern of the note of a platform-collected order's money ("Click payment for order #A1B2: ..."). */
    public static function orderPaymentNoteLike(): string
    {
        return '% ' . LedgerService::ORDER_PAYMENT_NOTE . '%';
    }

    public static function isOrderPaymentNote(string $notes): bool
    {
        return str_contains($notes, ' ' . LedgerService::ORDER_PAYMENT_NOTE);
    }

    /** The SQL LIKE pattern of a legacy store-paid referral reward's note (StatementQuery). */
    public static function referralNoteLike(): string
    {
        return LedgerService::REFERRAL_NOTE . '%';
    }

    /** The SQL LIKE pattern of the netted part of a payout ("Payout #12: netted against the store's debt"). */
    public static function nettedNoteLike(): string
    {
        return '%: ' . PayoutService::NETTED_NOTE;
    }

    public static function isReferralNote(string $notes): bool
    {
        return str_starts_with($notes, LedgerService::REFERRAL_NOTE);
    }

    public static function isNettedNote(string $notes): bool
    {
        return str_ends_with($notes, ': ' . PayoutService::NETTED_NOTE);
    }

    /** The account whose balance the line moves; null for OTHER (either account). */
    public function account(): ?StatementAccount
    {
        return match ($this) {
            self::WALLET_COLLECTED, self::WALLET_DELIVERY_SERVICE, self::WALLET_COMMISSION, self::WALLET_COMMISSION_RETURNED, self::WALLET_REFUND_CLAWBACK,
            self::WALLET_PAYOUT_NETTING, self::WALLET_PAYOUTS, self::WALLET_ADJUSTMENTS => StatementAccount::WALLET,
            self::OTHER => null,
            default => StatementAccount::DEBT,
        };
    }

    /**
     * The lines a statement shows for an account, in order (zeros included). OTHER is never shown (a statement with
     * such a row is refused) and the platform's referral bonus is no line of the store's money.
     *
     * @return list<self>
     */
    public static function shownFor(StatementAccount $account): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $line) => $line->account() === $account && $line !== self::PLATFORM_REFERRAL_BONUS,
        ));
    }

    /** A line of a store RIZQIM delivers for: any other statement does not have it, not even with a zero (StatementResult). */
    public function isDeliveryService(): bool
    {
        return in_array($this, [self::WALLET_DELIVERY_SERVICE, self::DEBT_DELIVERY_SERVICE, self::DEBT_DELIVERY_SERVICE_RETURNED], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::WALLET_COLLECTED => 'RIZQIM orqali kelgan pul (hamyonga)',
            self::WALLET_DELIVERY_SERVICE => 'RIZQIM yetkazish xizmati (hamyondan)',
            self::WALLET_COMMISSION => 'Komissiya (hamyondan)',
            self::WALLET_COMMISSION_RETURNED => 'Qaytarilgan komissiya (hamyonga)',
            self::WALLET_REFUND_CLAWBACK => 'Qaytarishda qaytarib olingan pul (hamyondan)',
            self::WALLET_PAYOUT_NETTING => "Pul yechishdan qarzga o'tkazilgan",
            self::WALLET_PAYOUTS => "Restoranga o'tkazilgan pul",
            self::WALLET_ADJUSTMENTS => "Qo'lda tuzatishlar (hamyon)",
            self::DEBT_DELIVERY_SERVICE => 'RIZQIM yetkazish xizmati (qarzga)',
            self::DEBT_DELIVERY_SERVICE_RETURNED => "Qaytarishda RIZQIM o'z zimmasiga olgan pul (qarzdan)",
            self::DEBT_COMMISSION => 'Komissiya (qarzga)',
            self::DEBT_REFERRAL_LEGACY => "Do'st taklifi bonusi (eski: restoran to'lagan)",
            self::DEBT_COMMISSION_RETURNED => 'Qaytarilgan komissiya (qarzdan)',
            self::DEBT_REFUND_CLAWBACK => "Qaytarishda qarzga qo'shilgan pul",
            self::DEBT_COLLECTED_NETTING => "RIZQIM orqali kelgan puldan yopilgan qarz",
            self::DEBT_PAYOUT_NETTING => 'Pul yechishdan yopilgan qarz',
            self::DEBT_STORE_TOPUPS => "Restoran o'zi to'lagan (to'ldirish)",
            self::DEBT_SUBSCRIPTIONS => 'Obuna hisob-fakturalari',
            self::DEBT_SUBSCRIPTION_VOIDS => 'Bekor qilingan obuna hisob-fakturalari',
            self::DEBT_ADJUSTMENTS => "Qo'lda tuzatishlar (qarz)",
            self::PLATFORM_REFERRAL_BONUS => "Do'st taklifi bonusi (RIZQIM to'lagan, restoranga ta'sir qilmaydi)",
            self::OTHER => "Tasniflanmagan yozuvlar",
        };
    }
}
