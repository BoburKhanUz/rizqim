<?php

namespace App\Domain\CustomerApp\Identity\Console;

use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRedactor;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\TokenService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9, C0-S1 (plan 3.1): support gives a customer account a new phone after checking who the person is (somebody
 * who lost both the old number and Telegram cannot change it themselves). The phone becomes the account's login
 * phone, every session of the account ends and its installs are forgotten, and the change is audited with the
 * reason. Refused when another customer holds the proof of that phone, and for anything but a customer account.
 */
class ChangeCustomerPhone extends Command
{
    protected $signature = 'customer:change-phone {user_id : users.id of the customer} {phone : the new phone, +998 and nine digits} {--reason= : why (required; kept in the audit log)}';

    protected $description = "Change a customer account's login phone on support's authority";

    public function handle(AccountLinkingService $linking, TokenService $tokens, KnownDevices $known, AuditLogger $audit): int
    {
        $phone = (string) $this->argument('phone');
        $reason = trim((string) $this->option('reason'));
        $user = ctype_digit((string) $this->argument('user_id')) ? User::find((int) $this->argument('user_id')) : null;

        if (preg_match('/\A\+998\d{9}\z/', $phone) !== 1) {
            return $this->refuse('The phone must be +998 and nine digits.');
        }
        if ($reason === '') {
            return $this->refuse('--reason is required.');
        }
        if (!$user || $user->role !== UserRole::CUSTOMER || $user->isPlatformAccount()) {
            return $this->refuse('No such customer account (staff and platform accounts are not changed here).');
        }
        if ($user->phone === $phone) {
            return $this->refuse('The account already has this phone.');
        }

        $changed = $linking->withPhoneLock($phone, fn () => DB::transaction(function () use ($linking, $tokens, $known, $audit, $user, $phone, $reason) {
            if ($linking->candidates($phone)->contains(fn (User $holder) => (int) $holder->id !== (int) $user->id)
                || $linking->platformAccountHoldsPhone($phone)) {
                return false;
            }

            $before = $user->phone;
            $linking->proveBySms($user, $phone);
            // C0-I1: the marker an erased account left under the new phone, as after any proof
            app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($user, $phone);
            $tokens->revokeAllForUser($user);
            $known->forgetAll($user);

            $audit->record('customer.phone_changed', $user, ['phone' => AuditRedactor::maskPhone($before)], ['phone' => AuditRedactor::maskPhone($phone)], [
                'via' => 'support',
                'reason' => $reason,
            ], ['actor' => null, 'device' => null, 'store_id' => null, 'branch_id' => null]);

            return true;
        }));

        if (!$changed) {
            return $this->refuse('Another account holds the proof of this phone. Nothing was changed.');
        }

        $this->info("Customer #{$user->id}: the phone was changed, every session ended.");

        return self::SUCCESS;
    }

    private function refuse(string $why): int
    {
        $this->error($why);

        return self::FAILURE;
    }
}
