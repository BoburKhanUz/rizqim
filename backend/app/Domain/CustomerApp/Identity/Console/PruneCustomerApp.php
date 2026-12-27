<?php

namespace App\Domain\CustomerApp\Identity\Console;

use App\Domain\CustomerApp\Identity\PhoneProofReturn;
use App\Domain\CustomerApp\Identity\SignInNotices;
use Illuminate\Console\Command;

/**
 * Phase 9, C0-S1 (plan 5): the daily clean-up of the customer app's sign-in bookkeeping. Sign-in notices are kept
 * customer_app.sign_in_notice.keep_days (30) days.
 */
class PruneCustomerApp extends Command
{
    protected $signature = 'customer-app:prune';

    protected $description = 'Delete sign-in notices and phone proof handovers of the customer app older than their keeping period';

    public function handle(SignInNotices $notices, PhoneProofReturn $returns): int
    {
        $this->info("Sign-in notices deleted: {$notices->prune()}");
        $this->info("Phone proof handovers deleted: {$returns->prune()}");

        return self::SUCCESS;
    }
}
