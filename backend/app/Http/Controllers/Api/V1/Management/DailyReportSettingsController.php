<?php

namespace App\Http\Controllers\Api\V1\Management;

use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Enums\Permission;
use App\Jobs\SendOwnerDailyReport;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Telegram\TelegramBotApi;
use App\Support\StoreTimezone;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Wave H (docs/H_DESIGN.md 4): the owner's nightly Telegram report — its settings and a test send. `settings.manage`,
 * never from a staff PIN session; store-wide (a caller bound to one branch gets 403 `store_wide_only`). Not behind
 * `billing.unlocked`: switching the report off works with a locked subscription too. Every change is audited.
 */
#[Group('Owner: reports', "Savdo hisobotlari: davr, eng ko'p sotilganlar, kanal va filial bo'yicha, CSV eksport (P2-12).")]
class DailyReportSettingsController extends ManagementController
{
    private const STORE_WIDE = "Kunlik hisobot sozlamalari butun restoran uchun: ularni faqat restoran egasi yoki butun restoran menejeri ko'radi va o'zgartiradi.";

    /**
     * Nightly Telegram report settings
     *
     * The store's settings (the defaults while nothing was saved: on, 23:30, `owners`). `recipients`: `owners` — each
     * owner's private Telegram chat; `store_chat` — the store's group (the owners when no group is linked).
     * `branch_ids` null: every branch. `send_times`: the local times that can be chosen. `paused`: why no report goes
     * out although it is on (`store_inactive`, `subscription_locked`, `subscription_ended`). `last_error`: `no_chat`
     * (nobody to send to), `chat_unreachable` (the bot is blocked or the group is gone: link it again) or
     * `telegram_failed`, until a report is delivered again. `last_run`: the latest report and its state (`pending`,
     * `sent`, `failed`, `unknown`, `skipped_empty`, `skipped_no_chat`, `skipped_paused`, `missed`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . OwnerDailyReports::SETTINGS . '}')]
    public function show(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, self::STORE_WIDE);
        $store = $this->currentStore($request);
        $reports = app(OwnerDailyReports::class);

        return $this->success($reports->present($store, $reports->settings($store)));
    }

    /**
     * Change the nightly Telegram report settings
     *
     * `send_time` is the store's local time, one of `send_times` (20:00–11:00, half-hour steps); the report sent at
     * it is about the business day twelve hours earlier (23:30: today, 06:00: yesterday). `per_branch`: one message
     * per branch instead of one for the store. Works with a locked subscription too. Audited
     * (`reports.daily_settings.updated`).
     *
     * `include_profit` (A1, off by default): after the report, a profit message of the day (recorded profit, food
     * cost %, recipe coverage %; with a low coverage it says so and gives no profit figure). It goes ONLY to
     * private chats — the owners, and the managers who hold `costs.view` or `costs.manage` (a manager tied to a
     * branch: that branch's figures only) — never to the store's group, whatever `recipients` is. Absent or null:
     * kept as it is.
     * Switching it on needs `costs.view` or `costs.manage` (403 `costs_permission_required`).
     *
     * `include_low_stock` (A3, on by default): after the report, a stock message per branch of the report — the
     * ingredients at or below their threshold ("kam qoldi", at most 15 a branch), the counts waiting for approval
     * and the number of write-offs of the day. Quantities only, never a price or an amount, so it goes to the
     * report's own chats (the store's group too) and needs no costs permission. Not sent when there is nothing to
     * say. Absent or null: kept as it is.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . OwnerDailyReports::SETTINGS . '}')]
    #[ApiDocResponse(403, type: 'array{success: false, message: string, data: array{reason: string}}', description: "Foyda xabarini yoqish uchun `costs.view` yoki `costs.manage` kerak (`costs_permission_required`)")]
    public function update(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, self::STORE_WIDE);
        $store = $this->currentStore($request);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'send_time' => ['required', 'string', Rule::in(OwnerDailyReports::sendTimes())],
            'recipients' => ['required', 'string', Rule::in(OwnerDailyReports::RECIPIENTS)],
            'branch_ids' => 'nullable|array|max:200',
            'branch_ids.*' => UzValidation::rowId(true),
            'per_branch' => 'nullable|boolean',
            'include_profit' => 'nullable|boolean',
            'include_low_stock' => 'nullable|boolean',
        ], UzValidation::messages([
            'send_time.in' => 'Yuborish vaqti 20:00 dan 11:00 gacha, yarim soatlik qadam bilan tanlanadi.',
            'recipients.in' => "Qabul qiluvchi noto'g'ri (owners yoki store_chat).",
        ]), [
            'enabled' => 'Hisobot holati',
            'send_time' => 'Yuborish vaqti',
            'recipients' => 'Qabul qiluvchi',
            'branch_ids' => 'Filiallar',
            'branch_ids.*' => 'Filial',
            'per_branch' => "Filial bo'yicha alohida",
            'include_profit' => 'Foyda xabari',
            'include_low_stock' => 'Ombor xabari',
        ]);

        $branchIds = isset($data['branch_ids']) ? array_values(array_unique(array_map('intval', $data['branch_ids']))) : null;
        if ($branchIds !== null && $branchIds !== [] && Branch::where('store_id', $store->id)->whereIn('id', $branchIds)->count() !== count($branchIds)) {
            throw ValidationException::withMessages(['branch_ids' => 'Filial topilmadi.']);
        }

        $reports = app(OwnerDailyReports::class);
        // A1: the profit message is switched ON only by somebody who may see costs (switching it off needs nothing
        // more than these settings do); absent or null keeps it as it is
        $includeProfit = isset($data['include_profit']) ? (bool) $data['include_profit'] : null;
        $user = $request->user();
        if ($includeProfit === true && !$reports->settings($store)->include_profit
            && !($user instanceof User && ($this->permissions->has($user, Permission::COSTS_VIEW) || $this->permissions->has($user, Permission::COSTS_MANAGE)))) {
            return $this->error("Foyda xabarini faqat tannarx va foydani ko'rish ruxsati bor foydalanuvchi yoqa oladi.", ['reason' => 'costs_permission_required'], 403);
        }

        $setting = $reports->update($store, [
            'enabled' => (bool) $data['enabled'],
            'send_time' => (string) $data['send_time'],
            'recipients' => (string) $data['recipients'],
            'branch_ids' => $branchIds,
            'per_branch' => (bool) ($data['per_branch'] ?? false),
            'include_profit' => $includeProfit,
            // A3: the stock message names no money: whoever may change these settings may switch it
            'include_low_stock' => isset($data['include_low_stock']) ? (bool) $data['include_low_stock'] : null,
        ], $request->user());

        return $this->success($reports->present($store, $setting), 'Kunlik hisobot sozlamalari saqlandi.');
    }

    /**
     * Send the nightly report now
     *
     * Queues the report of the last business day (or of `date`, at most 7 days back) to the current recipients right
     * away: a test of the settings, and the way to send a report again. It is sent even for a day without sales, and
     * no report run is written or changed. 422 `paused`: the store gets no report now (it is not active, or its
     * subscription is locked or ended: `paused` of the settings says which); 422 `no_chat`: nobody to send to (link
     * the store's group, or an owner signs in to the bot); 422 `telegram_not_configured`. At most 6 an hour. Audited (`reports.daily_report.test_sent`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{queued: true, business_date: string, chats: int}}')]
    #[ApiDocResponse(422, type: 'array{success: false, message: string, data: array{reason: string}}', description: "Restoranga hisobot yuborilmaydi (`paused`), yuboradigan chat yo'q (`no_chat`) yoki bot sozlanmagan (`telegram_not_configured`)")]
    public function test(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, self::STORE_WIDE);
        $store = $this->currentStore($request);
        $zone = StoreTimezone::of($store);
        $today = now()->setTimezone($zone)->toDateString();

        $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:' . $today, 'after_or_equal:' . now()->setTimezone($zone)->subDays(7)->toDateString()],
        ], UzValidation::messages([
            'date.date_format' => "Sana noto'g'ri (YYYY-MM-DD).",
            'date.before_or_equal' => "Sana kelajakda bo'lishi mumkin emas.",
            'date.after_or_equal' => "Hisobot ko'pi bilan 7 kun oldingi kun uchun yuboriladi.",
        ]), ['date' => 'Sana']);

        $reports = app(OwnerDailyReports::class);
        // No report for a store that is not active or whose subscription is locked or ended: not by a test either
        if ($reports->pausedReason($store) !== null) {
            return $this->error("Hisobot hozir yuborilmaydi: restoran faol emas yoki obuna to'xtatilgan.", ['reason' => 'paused'], 422);
        }
        if (!app(TelegramBotApi::class)->isConfigured()) {
            return $this->error('Telegram bot sozlanmagan.', ['reason' => 'telegram_not_configured'], 422);
        }
        $chats = $reports->chats($store, $reports->settings($store));
        if ($chats === []) {
            return $this->error("Hisobot yuboradigan Telegram chat yo'q: restoran guruhini bog'lang yoki restoran egasi botga kirsin.", ['reason' => 'no_chat'], 422);
        }

        $date = $request->filled('date') ? (string) $request->input('date') : OwnerDailyReports::businessDateFor(now(), $zone);
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::TEST, (int) $store->id, $date));
        app(AuditLogger::class)->record('reports.daily_report.test_sent', null, [], [], ['business_date' => $date, 'chats' => count($chats)], ['actor' => $request->user(), 'store_id' => (int) $store->id, 'branch_id' => null]);

        return $this->success(['queued' => true, 'business_date' => $date, 'chats' => count($chats)], 'Hisobot Telegramga yuborilmoqda.');
    }
}
