<?php

namespace App\Services\Finance\Reports\Statement;

/**
 * T2: the two accounts of a store's money statement. `wallet`: what RIZQIM owes the store
 * (store_wallet_transactions, + = wallet up). `debt`: what the store owes RIZQIM (store_transactions, + = debt up).
 */
enum StatementAccount: string
{
    case WALLET = 'wallet';
    case DEBT = 'debt';

    public function table(): string
    {
        return match ($this) {
            self::WALLET => 'store_wallet_transactions',
            self::DEBT => 'store_transactions',
        };
    }

    /** The stores column that holds the account's running balance. */
    public function balanceColumn(): string
    {
        return match ($this) {
            self::WALLET => 'wallet_balance',
            self::DEBT => 'debt_balance',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::WALLET => 'Hamyon (RIZQIM restoranga qarzdor)',
            self::DEBT => 'Qarz (restoran RIZQIMga qarzdor)',
        };
    }
}
