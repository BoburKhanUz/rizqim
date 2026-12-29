<?php

namespace App\Jobs;

use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Courier\Notify\CashMessages;

/**
 * Phase 7, K2-S5: brings one notice about a courier's cash up to date (CashMessages): another sum and its button, or how it
 * was settled. The rules of EditCourierCard: tried again after a passing failure, and by the hourly sweep.
 */
class EditCashNotice extends EditCourierCard
{
    protected function edit(TelegramOrderMessage $row): ?array
    {
        return app(CashMessages::class)->editOf($row);
    }
}
