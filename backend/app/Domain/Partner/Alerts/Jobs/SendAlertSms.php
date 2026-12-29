<?php

namespace App\Domain\Partner\Alerts\Jobs;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Alerts\OrderOutcome;
use App\Domain\Partner\Alerts\Push\AlertTexts;
use App\Domain\Partner\Alerts\SmsRecipient;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertDeliveryStatus;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Models\Order;
use App\Models\Store;
use App\Services\Admin\Monitoring\AlertNotifier;
use App\Services\Sms\SmsServiceInterface;
use App\Services\Telegram\TelegramMessenger;
use App\Support\StoreTimezone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4, step 3; 13): one SMS to one receiver, paid by RIZQIM. The caps (a store's calendar
 * day, the platform's hour) are counted from the rows of what was sent, one job at a time across all workers, so they
 * hold to the message. The row first, then the SMS, once: a gateway that answers too late is not asked again.
 */
class SendAlertSms extends AlertJob
{
    private const TIER = 3;

    private const CAPS_LOCK = 'order-alert-sms';

    public int $timeout = 60;

    /** Not promoted: a job queued before this property existed is read with null */
    public ?int $extraPhoneNo = null;

    /**
     * To a person ($userId) or to one of the branch's own numbers ($extraPhoneNo, its `n`): never the number itself.
     */
    public function __construct(public int $alertId, public ?int $userId, ?int $extraPhoneNo = null)
    {
        $this->extraPhoneNo = $extraPhoneNo;
        $this->toAlarmQueue();
    }

    public function handle(SmsServiceInterface $sms, AlertAudience $audience, OrderAlerts $alerts, TelegramMessenger $telegram, AlertNotifier $operators): void
    {
        // The last look at the order before money is spent; it also closes an alert whose listener failed
        if ($alerts->settle($this->alertId)) {
            return;
        }
        $platformFull = false;
        $claim = DB::transaction(function () use ($audience, &$platformFull) {
            if (DB::getDriverName() === 'pgsql') {
                DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::CAPS_LOCK]);
            }
            $alert = OrderAlert::query()->whereKey($this->alertId)->sharedLock()->first();
            $order = $alert !== null ? Order::query()->with('store')->find($alert->order_id) : null;
            if ($alert === null || $order === null || !$alert->state->isOpen() || OrderOutcome::of($alert, $order) !== null || now()->greaterThanOrEqualTo($alert->ring_until)) {
                return null;
            }
            // Still one of those to tell: SMS not switched off, the number not removed meanwhile
            $to = $audience->smsRecipients((int) $alert->store_id, $alert->branch_id)->first(fn (SmsRecipient $one) => $one->is($this->userId, $this->extraPhoneNo));
            // Told already: not again; another number in the place of one that was told is told too (SmsRecipient)
            $rows = OrderAlertDelivery::query()->where('alert_id', $alert->id)->where('channel', OrderAlertChannel::SMS->value)->get(['user_id', 'extra_phone_no', 'created_at'])->toBase();
            if ($to === null || $to->told($rows)) {
                return null;
            }
            $platformFull = $this->sentSince(now()->startOfHour()) >= (int) config('partner.alerts.sms.platform_hourly_limit');
            $allowed = !$platformFull && $this->sentSince($this->startOfDay($order->store), (int) $alert->store_id) < (int) config('partner.alerts.sms.store_daily_limit');
            $row = OrderAlertDelivery::query()->createOrFirst(
                ['alert_id' => $alert->id, 'channel' => OrderAlertChannel::SMS, 'tier' => self::TIER, 'user_id' => $this->userId, 'extra_phone_no' => $to->rowNo($rows)],
                [
                    'store_id' => $alert->store_id,
                    'sent_at' => $allowed ? now() : null,
                    'provider_status' => $allowed ? null : OrderAlertDeliveryStatus::DROPPED,
                    'created_at' => now(),
                ],
            );

            return $allowed && $row->wasRecentlyCreated
                ? [$row, $to->phone, AlertTexts::sms($order, max(0, (int) $alert->started_at->diffInSeconds(now())))]
                : null;
        });

        if ($platformFull) {
            $this->tellTheOperator($telegram, $operators);
        }
        if ($claim === null) {
            return;
        }
        [$row, $phone, $text] = $claim;
        try {
            $sent = $sms->send($phone, $text, (int) config('partner.alerts.sms.ttl_s'));
        } catch (Throwable $e) {
            report($e);
            $sent = false;
        }
        OrderAlertDelivery::query()->whereKey($row->id)->update(['provider_status' => ($sent ? OrderAlertDeliveryStatus::SENT : OrderAlertDeliveryStatus::FAILED)->value]);
    }

    /** What went out, a failed one too: whether the gateway counts it is not known here. */
    private function sentSince(\DateTimeInterface $since, ?int $storeId = null): int
    {
        return OrderAlertDelivery::query()->where('channel', OrderAlertChannel::SMS->value)->sent()
            ->where('created_at', '>=', $since)
            ->when($storeId !== null, fn ($query) => $query->where('store_id', $storeId))
            ->count();
    }

    private function startOfDay(?Store $store): \DateTimeInterface
    {
        $zone = StoreTimezone::of($store);

        return now()->copy()->setTimezone($zone)->startOfDay()->utc();
    }

    /** Once an hour: until the next one no SMS of the alarm leaves, for any store. */
    private function tellTheOperator(TelegramMessenger $telegram, AlertNotifier $operators): void
    {
        $chatId = $operators->chatId();
        if ($chatId === null || !Cache::add('order-alert-sms:full:' . now()->format('YmdH'), 1, 3600)) {
            return;
        }
        $limit = (int) config('partner.alerts.sms.platform_hourly_limit');
        $telegram->sendMessage($chatId, "⚠️ Buyurtma signali: soatlik SMS chegarasi ({$limit} ta) tugadi. Keyingi soatgacha javobsiz buyurtmalar bo'yicha SMS yuborilmaydi: nazorat markazidagi ro'yxatni kuzating.", ['parse_mode' => null]);
    }
}
