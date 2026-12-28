<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\AlertEngine;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Events\OrderCreated;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\PushFixtures;

/**
 * Phase 8, H0-S1: the alarm with a clock that stands still. The sync queue runs a delayed job at once, and a step that
 * is not due does nothing, so a step happens only when a test moves the clock (runTo) and runs what is due.
 */
trait AlertEngineFixtures
{
    use PartnerFixtures;
    use PushFixtures;

    /** @var list<array{0: string, 1: string, 2: int|null}> phone, text, ttl */
    protected array $sms = [];

    protected Carbon $start;

    /** @var array{uuid: string, refresh_token: string} of the last signedInByPhone() */
    protected array $lastSignIn;

    protected function setUpAlarm(): void
    {
        $this->start = Carbon::parse('2027-01-15T08:00:00Z');
        Carbon::setTestNow($this->start);
        $this->setUpLifecycleStore();
        $this->setUpPush();
        $this->fakeFirebase();
        config(['services.telegram.bot_token' => 'test-bot', 'services.telegram.ops_chat_id' => '-100999']);
        $this->store->update(['telegram_admin_chat_id' => '-100123']);
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $text, ?int $ttl = null) {
            $this->sms[] = [$phone, $text, $ttl];

            return true;
        });
        $this->partnerApp(true);
    }

    protected function ready(User $user, string $token = 'ready'): Device
    {
        $phone = $this->phone($user, DeviceType::PARTNER_MOBILE, $token);
        $phone->forceFill(['alert_ready_at' => now()])->save();

        return $phone;
    }

    /**
     * $user signs in by the SMS code to their own phone, as the partner app does it, with $token as its push token:
     * POST /auth/phone/send-code, verify and, where the number has more accounts, select-account. $user's number has to
     * be a login phone (verified) before that moment, $minutesAgo before the alarm's clock.
     */
    protected function signedInByPhone(User $user, string $token, int $minutesAgo = 60): Device
    {
        $now = now();
        config(['auth.phone_login.sms_to_unknown_phones' => true]);
        Carbon::setTestNow($now->copy()->subMinutes($minutesAgo));
        $this->app['auth']->forgetGuards();
        $before = count($this->sms);
        $this->postJson('/api/v1/auth/phone/send-code', ['phone' => $user->phone])->assertOk();
        preg_match('/\d{6}/', $this->sms[$before][1], $code);
        array_splice($this->sms, $before);
        $device = ['type' => DeviceType::PARTNER_MOBILE->value, 'name' => 'Telefon', 'platform' => 'android', 'push_token' => $token];
        $answer = $this->postJson('/api/v1/auth/phone/verify', ['phone' => $user->phone, 'code' => $code[0], 'account' => 'staff', 'device' => $device]);
        if ($answer->status() === 409) {
            $answer = $this->postJson('/api/v1/auth/phone/select-account', ['selection_token' => $answer->json('data.selection_token'), 'user_id' => $user->id, 'device' => $device]);
        }
        $this->assertSame($user->id, $answer->assertOk()->json('data.user.id'));
        $this->lastSignIn = ['uuid' => $answer->json('data.device.uuid'), 'refresh_token' => $answer->json('data.refresh_token')];
        Carbon::setTestNow($now);

        return Device::query()->where('uuid', $this->lastSignIn['uuid'])->firstOrFail();
    }

    /** The holder typed the SMS code for this number (User::PHONE_VIA_SMS), a day before the alarm's clock. */
    protected function provenPhone(User $user, ?string $number = null): User
    {
        $user->forceFill(['phone' => $number ?? $user->phone])->save();
        $user->forceFill(['phone_verified_at' => $this->start->copy()->subDay(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

        return $user;
    }

    protected function till(?Branch $branch = null, ?Carbon $seen = null): Device
    {
        $branch ??= $this->branch;

        return Device::create([
            'user_id' => $this->owner->id, 'store_id' => $branch->store_id, 'branch_id' => $branch->id, 'type' => DeviceType::POS, 'app' => DeviceApp::CASHIER,
            'name' => 'Kassa', 'platform' => 'android', 'last_seen_at' => $seen ?? now(),
        ]);
    }

    /** A cash order the customer just placed, as the checkout announces it. */
    protected function placed(array $over = []): Order
    {
        $order = $this->makeOrder(OrderStatus::NEW, $over);
        event(new OrderCreated($order));

        return $order->refresh();
    }

    protected function alertOf(Order $order): ?OrderAlert
    {
        return OrderAlert::query()->where('order_id', $order->id)->first();
    }

    /** Moves the clock second by second of what is planned, up to $seconds after the start, running each step when due. */
    protected function runTo(int $seconds): void
    {
        $end = $this->start->copy()->addSeconds($seconds);
        while (true) {
            $next = OrderAlert::query()->ringing()->where('next_ring_at', '<=', $end)->orderBy('next_ring_at')->orderBy('id')->first();
            if ($next === null) {
                break;
            }
            if ($next->next_ring_at->isAfter(now())) {
                Carbon::setTestNow($next->next_ring_at);
            }
            app(AlertEngine::class)->step($next->id);
        }
        Carbon::setTestNow($end);
    }

    /**
     * The pushes of the alarm sent so far.
     *
     * @return list<array<string, mixed>> the `message` of each
     */
    protected function pushes(?string $event = null): array
    {
        return $this->fcmRequests()->map(fn (Request $request) => $request['message'])
            ->filter(fn (array $message) => ($message['data']['type'] ?? null) === 'order_alert' && ($event === null || $message['data']['event'] === $event))
            ->values()->all();
    }

    /**
     * @return array<string, list<int>> push token => the numbers of its rings
     */
    protected function rung(): array
    {
        $rung = [];
        foreach ($this->pushes('ring') as $message) {
            $rung[$message['token']][] = (int) $message['data']['seq'];
        }

        return $rung;
    }

    /**
     * @return list<string> what the bot wrote to the chat
     */
    protected function telegramTo(string $chatId): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), 'api.telegram.org') && str_contains($request->url(), 'sendMessage') && (string) $request['chat_id'] === $chatId)
            ->map(fn ($pair) => (string) $pair[0]['text'])->values()->all();
    }

    /**
     * @return list<string> the reminders among them
     */
    protected function reminders(): array
    {
        return array_values(array_filter($this->telegramTo('-100123'), fn (string $text) => str_starts_with($text, '⚠️')));
    }

    protected function deliveries(string $channel): int
    {
        return OrderAlertDelivery::query()->where('channel', $channel)->count();
    }
}
