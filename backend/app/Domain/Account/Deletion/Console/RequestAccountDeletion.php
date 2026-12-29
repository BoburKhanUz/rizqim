<?php

namespace App\Domain\Account\Deletion\Console;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionException;
use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\DeletionNotices;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Models\User;
use App\Services\Audit\AuditRedactor;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9 (third review, m4): support asks for the deletion of a customer's account on the customer's behalf: a
 * person who reaches neither the app nor the Mini App, or a request that came by letter.
 *
 *   php artisan account-deletion:request 12345 --reason="ariza, 27.12.2026" --by="operator Dilnoza, murojaat 123"
 *
 * WHO the person is has to be checked before (docs/OPERATIONS.md, 47.3): the command cannot. It shows whose account
 * it is (masked), what is lost with it, and asks; without a person at the prompt (--no-interaction) the answer is no.
 *
 * What follows is the ordinary request (AccountDeletion::request, `via` = admin), only without the SMS code: refused
 * while an order is open or money is owed to the customer, every session ends, Telegram is told, the same waiting
 * time, the same reminder and holds, and the person can take it back by signing in. It works with
 * ACCOUNT_DELETION_ENABLED off (that switch is for what a customer does alone), but not without the marker key: on
 * its day the erasure of an account with a debt would stop at it.
 *
 * Refused for a store's employee or owner, a courier, a RIZQIM account, the app stores' reviewer account and a blocked
 * account. --reason and --by are required and go to the audit entry `account.deletion_requested`.
 */
class RequestAccountDeletion extends Command
{
    protected $signature = 'account-deletion:request
        {user_id : users.id of the customer}
        {--reason= : Why (required; goes to the audit journal)}
        {--by= : Who asked: a name or a ticket (required; goes to the audit journal)}';

    protected $description = "Mijoz nomidan hisobini o'chirishni so'raydi (qo'llab-quvvatlash uchun, tasdiqlash va audit yozuvi bilan)";

    public function handle(AccountDeletion $deletion, ErasedAccountMarkers $markers): int
    {
        $reason = mb_substr(trim((string) $this->option('reason')), 0, 200);
        $by = mb_substr(trim((string) $this->option('by')), 0, 80);
        if ($reason === '' || $by === '') {
            return $this->refuse("--reason va --by shart: nima uchun va kim so'ragani audit jurnaliga yoziladi.");
        }
        if (!$markers->keyConfigured()) {
            return $this->refuse("ACCOUNT_DELETION_MARKER_KEY o'rnatilmagan: avval kalitni o'rnating (docs/OPERATIONS.md, 47.1).");
        }

        $id = (string) $this->argument('user_id');
        $user = ctype_digit($id) && strlen($id) < 19 ? User::find((int) $id) : null;
        if ($user === null || $user->getAttribute('erased_at') !== null) {
            return $this->refuse("Bunday hisob yo'q yoki u allaqachon o'chirilgan.");
        }
        if (AccountDeletion::isStaffAccount($user) || $user->is_app_review) {
            return $this->refuse("Bu mijoz hisobi emas (xodim, do'kon egasi, kuryer yoki RIZQIM hisobi): u bu yerda o'chirilmaydi.");
        }
        if ($user->isBlocked()) {
            return $this->refuse("Hisob bloklangan: bloklangan hisob o'chirilmaydi.");
        }
        if (($pending = $deletion->pending((int) $user->id)) !== null) {
            $this->info("Bu hisobni o'chirish allaqachon so'ralgan (holati: " . AccountDeletion::shown($pending)['state'] . '). Hech narsa o\'zgarmadi.');

            return self::SUCCESS;
        }
        if ($deletion->blocker($user) !== null) {
            return $this->refuse(AccountDeletion::activeOrders((int) $user->id)->getMessage());
        }

        $balance = (string) DB::table('users')->where('id', $user->id)->value('balance');
        $atStake = AccountDeletion::atStake(Money::of($balance));
        $this->table(['Hisob', "#{$user->id}"], [
            ['Ism', self::maskName((string) $user->name)],
            ['Telefon', AuditRedactor::maskPhone($user->phone) ?: "yo'q"],
            ['Telegram', $user->hasTelegram() ? 'ulangan' : "yo'q"],
            ['Ochilgan', $user->created_at?->format('m.Y') ?? '?'],
            ['Keshbek', $atStake->isPositive() ? "{$atStake->toString()} so'm (kuyib ketadi)" : "yo'q"],
            ['Qarz', str_starts_with($balance, '-') ? substr($balance, 1) . " so'm" : "yo'q"],
            ['Kutish', $deletion->waitDays() . ' kun'],
        ]);
        if (!$this->confirm("Shu hisobni o'chirish so'ralsinmi? Hamma seanslari hozir yopiladi", false)) {
            $this->warn("Bekor qilindi: hech narsa o'zgarmadi.");

            return self::FAILURE;
        }

        try {
            // "No keshbek" was confirmed when none was shown: one that arrived meanwhile is refused, not given up unseen
            $request = $deletion->request($user, null, $atStake->isPositive(), null, AccountDeletionRequest::VIA_ADMIN, ['reason' => $reason, 'by' => $by]);
        } catch (AccountDeletionException $e) {
            return $this->refuse($e->getMessage() . " Hech narsa o'zgarmadi; buyruqni qayta ishga tushiring.");
        }

        $this->info("So'rov yozildi: #{$user->id} hisob " . DeletionNotices::day($request) . " kuni o'chiriladi. Shu kungacha hisob egasi ilovaga kirib bekor qilishi mumkin.");

        return self::SUCCESS;
    }

    /** "Aziz Karimov" → "A*** K***": enough to compare with what the person says, not enough to read a customer out */
    private static function maskName(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $words === [] ? "yo'q" : implode(' ', array_map(fn (string $word) => mb_substr($word, 0, 1) . '***', $words));
    }

    private function refuse(string $why): int
    {
        $this->error($why);

        return self::FAILURE;
    }
}
