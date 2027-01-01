<?php

namespace App\Domain\Pos\Accounts;

use App\Domain\Customers\CustomerTelegramLookup;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\NotificationType;
use App\Jobs\SendDebtReminder;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CustomerAccount;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Wave U-1: the reminder of a nasiya debt a manager or the owner sends the customer on Telegram by hand ("Eslatma
 * yuborish"; docs/API.md "Nasiya eslatmasi"). Built like the booking confirmation
 * (App\Domain\Pos\Booking\BookingConfirmationService): a preview with the text the apps show and copy, and a send that
 * is audited and queued after the commit.
 *
 * Who is written to: only a `customer` account (never a corporate one) that owes, has a phone, and whose phone belongs
 * to a RIZQIM customer of this store (or of no store yet) with a Telegram chat with the bot, not blocked, who has not
 * switched NotificationType::DEBT_REMINDERS off (CustomerTelegramLookup, the booking confirmation's rule). Nobody
 * else gets anything: there is no SMS; the preview still carries the text so the owner can copy it and send it
 * themselves.
 *
 * The text names the store, the debt in whole so'm and how to reach the branch. It never has the customer's name, the
 * phone or what was bought: a cashier's typo in the phone must not hand a stranger somebody's name and purchases.
 * Plain text (no Markdown), so a store name never breaks it.
 *
 * Limits, all checked on the server:
 *  - the branch's switch `pos_settings.debt_reminders.enabled` (off by default; 403 `debt_reminders_disabled`);
 *  - a cooldown: one reminder per account in `cooldown_days` (3 by default), claimed with one conditional UPDATE of
 *    customer_accounts.last_reminded_at, so two presses at once send one message (422 `reminder_cooldown`);
 *    for a store-wide account the longest `cooldown_days` among the branches with reminders on (cooldownDays());
 *  - a cap per store: DAILY_LIMIT reminders in one calendar day of the store's time zone, counted from the audit rows
 *    under the store's advisory lock (422 `reminder_daily_limit`);
 *  - hours: only from 09:00 up to 21:00 in the store's time zone (422 `quiet_hours`). A refused reminder is not kept
 *    for later: nothing leaves at a time the sender did not see. The queue worker checks the hours again and the
 *    Bot API call carries 21:00 as its deadline (App\Jobs\SendDebtReminder, review U-S5).
 *
 * Money is never touched: no charge, repayment or payment path reads or waits for anything here. The claim's UPDATE
 * holds the account's row lock only until this short transaction commits.
 */
class DebtReminderService
{
    /** Reminders a store may send in one calendar day of its time zone. */
    public const DAILY_LIMIT = 50;

    /** Reminders leave from this hour (inclusive) up to QUIET_FROM_HOUR (exclusive), in the store's time zone. */
    public const ALLOWED_FROM_HOUR = 9;

    public const QUIET_FROM_HOUR = 21;

    public const AUDIT_ACTION = 'customer_account.reminder_sent';

    /** callback_data of the inline buttons under a reminder (App\Services\Telegram\TelegramCallbackHandler). */
    public const CALLBACK_OFF = 'debt_reminders:off';

    public const CALLBACK_ON = 'debt_reminders:on';

    public const BUTTON_OFF = "🔕 Eslatmalarni o'chirish";

    public const BUTTON_ON = '🔔 Eslatmalarni qayta yoqish';

    /** The OpenAPI shape of the preview (GET .../reminder). */
    public const PREVIEW = 'array{text: string|null, channels: array{telegram: bool}, enabled: bool, cooldown_days: int, can_send: bool, reason: \\App\\Domain\\Pos\\Accounts\\DebtReminderRefusal|null, reason_text: string|null, last_reminded_at: string|null, next_allowed_at: string|null}';

    public function __construct(
        protected CustomerTelegramLookup $lookup,
        protected AuditLogger $audit,
    ) {}

    /**
     * The reminder as the apps show and copy it, and whether it can go now.
     *
     * `text` is null only when there is nothing to remind of (a corporate account, no debt). `channels.telegram`: the
     * debtor can be written to. `reason`: the first thing that stops a send right now (null: it can go), with
     * `reason_text` for the cashier.
     *
     * @return array{text: string|null, channels: array{telegram: bool}, enabled: bool, cooldown_days: int, can_send: bool, reason: string|null, reason_text: string|null, last_reminded_at: string|null, next_allowed_at: string|null}
     */
    public function preview(CustomerAccount $account, ?Branch $branch): array
    {
        $store = Store::findOrFail($account->store_id);
        $settings = ['cooldown_days' => $this->cooldownDays($account, $branch)] + $this->settings($branch);
        $remindable = !$account->isCorporate() && Money::of($account->balance)->isPositive();
        $telegram = $remindable && $this->recipient($account) !== null;
        $next = $this->nextAllowedAt($account, $settings['cooldown_days']);

        $refusal = match (true) {
            !$settings['enabled'] => DebtReminderRefusal::DISABLED,
            $account->isCorporate() => DebtReminderRefusal::CORPORATE,
            !$remindable => DebtReminderRefusal::NO_DEBT,
            $account->phone === null => DebtReminderRefusal::NO_PHONE,
            !$telegram => DebtReminderRefusal::NO_TELEGRAM,
            $next !== null => DebtReminderRefusal::COOLDOWN,
            !$this->withinHours($store) => DebtReminderRefusal::QUIET_HOURS,
            $this->sentToday($store) >= self::DAILY_LIMIT => DebtReminderRefusal::DAILY_LIMIT,
            default => null,
        };

        return [
            'text' => $remindable ? $this->text($account, $store, $branch) : null,
            'channels' => ['telegram' => $telegram],
            'enabled' => $settings['enabled'],
            'cooldown_days' => $settings['cooldown_days'],
            'can_send' => $refusal === null,
            'reason' => $refusal?->value,
            'reason_text' => $refusal !== null ? $this->message($refusal, $store, $next) : null,
            'last_reminded_at' => $account->last_reminded_at?->toJSON(),
            'next_allowed_at' => $next?->toJSON(),
        ];
    }

    /**
     * Sends the reminder: claims the cooldown, writes the audit row and queues the message, in one transaction (the
     * message leaves after it commits). Refuses with a CustomerAccountException carrying a DebtReminderRefusal code.
     *
     * @return array{channel: string, last_reminded_at: string, next_allowed_at: string}
     */
    public function send(CustomerAccount $account, ?Branch $branch, User $actor): array
    {
        $store = Store::findOrFail($account->store_id);
        $settings = ['cooldown_days' => $this->cooldownDays($account, $branch)] + $this->settings($branch);

        if (!$settings['enabled']) {
            throw $this->refuse(DebtReminderRefusal::DISABLED, $store);
        }
        if ($account->isCorporate()) {
            throw $this->refuse(DebtReminderRefusal::CORPORATE, $store);
        }
        if (!Money::of($account->balance)->isPositive()) {
            throw $this->refuse(DebtReminderRefusal::NO_DEBT, $store);
        }
        if ($account->phone === null) {
            throw $this->refuse(DebtReminderRefusal::NO_PHONE, $store);
        }
        if (!$this->withinHours($store)) {
            throw $this->refuse(DebtReminderRefusal::QUIET_HOURS, $store);
        }
        $recipient = $this->recipient($account);
        if ($recipient === null) {
            throw $this->refuse(DebtReminderRefusal::NO_TELEGRAM, $store);
        }

        $now = CarbonImmutable::now();
        $cutoff = $now->subDays($settings['cooldown_days']);

        return DB::transaction(function () use ($account, $branch, $store, $settings, $actor, $recipient, $now, $cutoff) {
            // One sender of this store at a time past this point, so the day's count cannot be passed by a race. An
            // advisory lock of its own: no row a payment needs is held
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['debt_reminders:' . $store->id]);
            if ($this->sentToday($store) >= self::DAILY_LIMIT) {
                throw $this->refuse(DebtReminderRefusal::DAILY_LIMIT, $store);
            }

            // The claim: whoever moves the stamp sends the message. A debt repaid meanwhile is not reminded of
            $claimed = CustomerAccount::query()->whereKey($account->id)
                ->where('balance', '>', 0)
                ->where(fn ($query) => $query->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', $cutoff))
                ->toBase()
                ->update(['last_reminded_at' => $now]);

            $fresh = CustomerAccount::query()->whereKey($account->id)->firstOrFail();
            if ($claimed !== 1) {
                throw Money::of($fresh->balance)->isPositive()
                    ? $this->refuse(DebtReminderRefusal::COOLDOWN, $store, $this->nextAllowedAt($fresh, $settings['cooldown_days']) ?? $now)
                    : $this->refuse(DebtReminderRefusal::NO_DEBT, $store);
            }

            // Who, which account, how and how much: never the phone, the chat or the text
            $this->audit->record(self::AUDIT_ACTION, $fresh, [], [], [
                'channel' => 'telegram',
                'amount' => Money::of($fresh->balance)->toString(),
            ], ['actor' => $actor, 'store_id' => (int) $store->id, 'branch_id' => $branch !== null ? (int) $branch->id : $fresh->branch_id]);

            SendDebtReminder::dispatch((int) $fresh->id, (int) $recipient->id, $this->text($fresh, $store, $branch));

            return [
                'channel' => 'telegram',
                'last_reminded_at' => $now->toJSON(),
                'next_allowed_at' => $now->addDays($settings['cooldown_days'])->toJSON(),
            ];
        });
    }

    /**
     * The message: the store, the debt, how to reach the branch. No name, no phone of the customer, no purchases.
     */
    public function text(CustomerAccount $account, Store $store, ?Branch $branch): string
    {
        $phone = trim((string) ($branch?->phone ?: $store->phone));
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $store->name));

        return implode("\n", [
            '🧾 ' . $name,
            'Hurmatli mijoz, nasiya hisobingizda ' . PosOwnerAlerts::sum($account->balance) . ' qarz bor.',
            "To'lovni kassada qilishingiz mumkin." . ($phone !== '' ? ' Savollar uchun: ' . $phone . '.' : ''),
            'Rahmat!',
        ]);
    }

    /**
     * The inline keyboard under a reminder: the customer switches reminders off (or back on) themselves.
     *
     * @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>}
     */
    public static function keyboard(bool $off = true): array
    {
        return ['inline_keyboard' => [[$off
            ? ['text' => self::BUTTON_OFF, 'callback_data' => self::CALLBACK_OFF]
            : ['text' => self::BUTTON_ON, 'callback_data' => self::CALLBACK_ON]]]];
    }

    /**
     * The branch whose switch and phone apply: the account's own branch, else the one the caller acts in (a branch
     * manager, a till), else the one the caller named. A store-wide caller with a store-wide account and no branch
     * named: the store's first branch that has reminders on, so an owner who switched them on anywhere can use them.
     */
    public function branchFor(CustomerAccount $account, ?int $actingBranchId, ?int $requestedBranchId = null): ?Branch
    {
        $id = $account->branch_id ?? $actingBranchId ?? $requestedBranchId;
        if ($id !== null) {
            return Branch::query()->where('store_id', $account->store_id)->whereKey($id)->first();
        }

        $branches = Branch::query()->where('store_id', $account->store_id)->orderBy('id')->get();

        return $branches->first(fn (Branch $branch) => $this->settings($branch)['enabled']) ?? $branches->first();
    }

    /**
     * @return array{enabled: bool, cooldown_days: int}
     */
    public function settings(?Branch $branch): array
    {
        $stored = $branch?->getAttribute('pos_settings');
        if (is_string($stored)) {
            $stored = json_decode($stored, true);
        }

        return PosSettings::resolve(is_array($stored) ? $stored : null)['debt_reminders'];
    }

    /**
     * The cooldown that holds for this account. A branch's own account: that branch's setting (the caller's, as
     * branchFor() picks the account's branch). A store-wide account is every branch's, so the longest cooldown among
     * the store's branches that have reminders on: a branch set to one day cannot remind again an account another
     * branch set to thirty. With reminders on nowhere, the caller's branch setting (nothing is sent anyway).
     */
    public function cooldownDays(CustomerAccount $account, ?Branch $branch): int
    {
        $own = $this->settings($branch)['cooldown_days'];
        if ($account->branch_id !== null) {
            return $own;
        }

        $longest = Branch::query()->where('store_id', $account->store_id)->get()
            ->map(fn (Branch $branch) => $this->settings($branch))
            ->filter(fn (array $settings) => $settings['enabled'])
            ->max('cooldown_days');

        return is_int($longest) ? $longest : $own;
    }

    /**
     * The customer the reminder goes to, or null (CustomerTelegramLookup; a blocked account is never written to).
     */
    private function recipient(CustomerAccount $account): ?User
    {
        return $this->lookup->find((int) $account->store_id, $account->phone, NotificationType::DEBT_REMINDERS, skipBlocked: true);
    }

    /**
     * When the cooldown of the last reminder ends; null when a reminder may go now.
     */
    private function nextAllowedAt(CustomerAccount $account, int $cooldownDays): ?CarbonImmutable
    {
        if ($account->last_reminded_at === null) {
            return null;
        }
        $next = CarbonImmutable::instance($account->last_reminded_at)->addDays($cooldownDays);

        return $next->isFuture() ? $next : null;
    }

    /**
     * 09:00 up to 21:00 on the store's clock.
     */
    private function withinHours(Store $store): bool
    {
        return $this->allowedUntil($store) !== null;
    }

    /**
     * The end of today's hours (21:00 on the store's clock) while a reminder may go now, null outside them. The
     * worker asks again with it (App\Jobs\SendDebtReminder) and hands it to Telegram as the delivery deadline.
     */
    public function allowedUntil(Store $store): ?CarbonImmutable
    {
        $now = CarbonImmutable::now(StoreTimezone::of($store));
        if ($now->hour < self::ALLOWED_FROM_HOUR || $now->hour >= self::QUIET_FROM_HOUR) {
            return null;
        }

        return $now->setTime(self::QUIET_FROM_HOUR, 0);
    }

    /**
     * Reminders the store sent in today's calendar day of its time zone (the day's bounds compared in UTC).
     */
    private function sentToday(Store $store): int
    {
        $start = CarbonImmutable::now(StoreTimezone::of($store))->startOfDay();

        return AuditLog::query()
            ->where('store_id', $store->id)
            ->where('action', self::AUDIT_ACTION)
            ->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $start->addDay()->utc())
            ->count();
    }

    private function refuse(DebtReminderRefusal $refusal, Store $store, ?CarbonImmutable $next = null): CustomerAccountException
    {
        return new CustomerAccountException($this->message($refusal, $store, $next), $refusal->value, $refusal->status(), $next !== null ? ['next_allowed_at' => $next->toJSON()] : []);
    }

    private function message(DebtReminderRefusal $refusal, Store $store, ?CarbonImmutable $next = null): string
    {
        return match ($refusal) {
            DebtReminderRefusal::DISABLED => "Nasiya eslatmasi bu filialda yoqilmagan. Biznes egasi uni POS sozlamalarida yoqadi; matnni nusxalab o'zingiz yuborishingiz mumkin.",
            DebtReminderRefusal::CORPORATE => 'Korxona hisobiga eslatma yuborilmaydi: unga oylik hisobot beriladi.',
            DebtReminderRefusal::NO_DEBT => "Bu hisobda qarz yo'q.",
            DebtReminderRefusal::NO_PHONE => "Hisobda telefon raqami yo'q.",
            DebtReminderRefusal::NO_TELEGRAM => "Mijozga Telegram orqali yozib bo'lmaydi. Matnni nusxalab o'zingiz yuboring.",
            DebtReminderRefusal::COOLDOWN => 'Bu mijozga yaqinda eslatma yuborilgan.'
                . ($next !== null ? ' Keyingisi: ' . $next->setTimezone(StoreTimezone::of($store))->format('d.m, H:i') . ' dan keyin.' : ''),
            DebtReminderRefusal::QUIET_HOURS => "Eslatma 09:00-21:00 oralig'ida yuboriladi.",
            DebtReminderRefusal::DAILY_LIMIT => 'Bugun yuborilgan eslatmalar soni chegaraga yetdi (' . self::DAILY_LIMIT . ' ta). Ertaga yuboring.',
        };
    }
}
