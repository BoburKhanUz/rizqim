<?php

namespace App\Domain\Account\Deletion\Console;

use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Domain\Account\Deletion\MarkerKeyMissing;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;

/**
 * Phase 9, C0-S3 (owner decision after the review): support takes a key off a marker of an erased account.
 *
 *   php artisan account-deletion:clear-marker --reason="raqam yangi egasida" --by="operator, murojaat 123"
 *       (asks for the phone number: typed at the prompt it stays out of the shell history and the process list)
 *   php artisan account-deletion:clear-marker --phone=+998901234567 --reason="..." --by="..."
 *   php artisan account-deletion:clear-marker --telegram=123456789 --reason="..." --by="..."
 *
 * When: a phone number the operator gave to somebody else (the new holder must not inherit a stranger's debt, ban
 * and "promo code already used"), or a person who settled with support. What it does (ErasedAccountMarkers::clear):
 * the key is taken off its marker; a marker with no key left is deleted, and a debt it still pointed at is written
 * off with a keshbek record. An account that had come by that key is freed of the ban and the promo uses, and the
 * debt it was handed is taken off its balance — only what still stands of it: what the account repaid meanwhile is
 * printed, not returned, and is support's to settle by hand; a debt of the account's own stays. When the keshbek
 * records do not add up to the balance, nothing is taken off and the command says so. An account that came back by
 * BOTH keys is the erased person themselves: only the key is dropped, the debt, the ban and the promo uses stay.
 *
 * --reason and --by (who asked: a name, a ticket) are required. Every run leaves an audit entry with them:
 * `account.marker_cleared` (the marker's id, which key, the amounts, the account it was lifted from), or
 * `account.marker_clear_not_found` when no marker has the key — an attempt is a question about a person ("does this
 * number have a marker?") and is written down too. The phone and the Telegram id are never written anywhere: the
 * journal is append-only and they are the personal data of somebody who asked to be forgotten.
 */
class ClearErasedAccountMarker extends Command
{
    public const ASK_PHONE = "Telefon raqami (Telegram ID bo'yicha qidirish uchun bo'sh qoldiring)";

    public const ASK_TELEGRAM = 'Telegram ID';

    protected $signature = 'account-deletion:clear-marker
        {--phone= : The phone number whose marker key is cleared (asked for when neither option is given)}
        {--telegram= : The Telegram id whose marker key is cleared}
        {--reason= : Why (required; goes to the audit journal)}
        {--by= : Who asked: a name or a ticket (required; goes to the audit journal)}';

    protected $description = "O'chirilgan hisob belgisidan (qarz, naqd taqiqi, promokod) telefon yoki Telegram kalitini olib tashlaydi (qo'llab-quvvatlash uchun, audit yozuvi bilan)";

    public function handle(ErasedAccountMarkers $markers, AuditLogger $audit): int
    {
        $reason = mb_substr(trim((string) $this->option('reason')), 0, 200);
        $by = mb_substr(trim((string) $this->option('by')), 0, 80);
        if ($reason === '' || $by === '') {
            $this->error('--reason va --by shart: nima uchun va kim so\'ragani audit jurnaliga yoziladi.');

            return self::FAILURE;
        }
        $phone = trim((string) $this->option('phone'));
        $telegram = trim((string) $this->option('telegram'));
        if ($phone === '' && $telegram === '') {
            $phone = trim((string) $this->ask(self::ASK_PHONE));
            $telegram = $phone === '' ? trim((string) $this->ask(self::ASK_TELEGRAM)) : '';
        }
        if (($phone === '') === ($telegram === '')) {
            $this->error('Telefon raqami yoki Telegram ID dan aynan bittasini bering.');

            return self::FAILURE;
        }
        $foundBy = $phone !== '' ? ErasedAccountMarkers::BY_PHONE : ErasedAccountMarkers::BY_TELEGRAM;
        $context = ['actor' => null, 'device' => null, 'store_id' => null, 'branch_id' => null, 'ip' => null];

        try {
            $cleared = $markers->clear($phone !== '' ? $phone : null, $telegram !== '' ? $telegram : null);
        } catch (MarkerKeyMissing) {
            $this->error("ACCOUNT_DELETION_MARKER_KEY o'rnatilmagan: belgini topib bo'lmaydi.");

            return self::FAILURE;
        }
        if ($cleared === null) {
            // `found_by`, not `key`: the journal's redactor blanks anything named like a secret
            $audit->record('account.marker_clear_not_found', null, [], [], ['found_by' => $foundBy, 'reason' => $reason, 'by' => $by], $context);
            $this->error('Bu kalit bilan belgi topilmadi.');

            return self::FAILURE;
        }

        $audit->record('account.marker_cleared', null, [], [], [
            'marker_id' => $cleared['marker_id'], 'found_by' => $foundBy, 'marker_deleted' => $cleared['marker_deleted'],
            'debt_written_off' => $cleared['debt_written_off'], 'applied_user_id' => $cleared['applied_user_id'],
            'lifted_from_user_id' => $cleared['lifted_from_user_id'], 'debt_carried' => $cleared['debt_carried'],
            'debt_taken_off' => $cleared['debt_taken_off'], 'already_repaid' => $cleared['already_repaid'], 'records_unclear' => $cleared['records_unclear'],
            'reason' => $reason, 'by' => $by,
        ], $context);

        $this->info($cleared['marker_deleted'] ? "Belgi o'chirildi (#{$cleared['marker_id']})." : "Kalit olib tashlandi; belgi (#{$cleared['marker_id']}) qoldi (ikkinchi kaliti yoki boshqa kalit bilan kelgan hisob uchun).");
        if ($cleared['debt_written_off'] !== '0.00') {
            $this->line("O'chirilgan hisobdagi qarz hisobdan chiqarildi: {$cleared['debt_written_off']} so'm.");
        }
        if ($cleared['lifted_from_user_id'] !== null) {
            $this->line("#{$cleared['lifted_from_user_id']} hisobdan naqd taqiqi va promokod belgisi olib tashlandi.");
            $this->line("Unga o'tkazilgan qarz: {$cleared['debt_carried']} so'm; balansidan olib tashlandi: {$cleared['debt_taken_off']} so'm.");
            if ($cleared['records_unclear']) {
                $this->warn("Hisobning keshbek yozuvlari balansiga to'g'ri kelmadi (balans yozuvsiz o'zgargan): qarzning qancha qismi qolganini aniqlab bo'lmadi, shuning uchun balansdan HECH NARSA olib tashlanmadi. Qarzni qo'lda tekshirib hal qiling.");
            } elseif ($cleared['already_repaid'] !== '0.00') {
                $this->warn("{$cleared['already_repaid']} so'm allaqachon qoplangan (hisob egasining keshbegi qarzga ketgan): bu summa QAYTARILMADI. Kerak bo'lsa, qo'lda hal qiling.");
            }
        } elseif ($cleared['applied_user_id'] !== null) {
            $this->line("Belgi #{$cleared['applied_user_id']} hisobga boshqa kalit orqali ham bog'langan (ikkala kalit bilan kelgan bo'lsa — bu o'chirilgan hisob egasining o'zi): u hisobda qarz, naqd taqiqi va promokod belgisi o'zgarmadi.");
        }

        return self::SUCCESS;
    }
}
