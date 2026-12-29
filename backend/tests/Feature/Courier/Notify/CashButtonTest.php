<?php

namespace Tests\Feature\Courier\Notify;

use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Jobs\SendTelegramRequest;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 7, K2-S5 (docs/PHASE7_PLAN.md 5.4, docs/PHASE7_K2_PLAN.md section 3, I-6): "Pulni oldim: N so'm" in Telegram.
 */
class CashButtonTest extends TestCase
{
    use CashNoticeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpNotices();
    }

    public function test_the_button_books_the_sum_it_shows_once(): void
    {
        $delivery = $this->refusedPickup();
        $token = $this->token();
        $this->assertSame('success', $this->press($this->manager));
        $this->assertSame("50 000 so'm qabul qilindi.", $this->answered());
        $handover = CourierCashHandover::query()->sole();
        $this->assertSame(['50000.00', $this->manager->id, $token, null, null], [(string) $handover->counted_amount, $handover->received_by, $handover->request_key, $handover->shift_id, $handover->cash_movement_id]);
        $this->assertStringContainsString("Olingan pul: 50 000 so'm. Qabul qildi: {$this->manager->name}.", $this->edited()['text']);
        $this->assertSame(['cash_received'], array_values(array_filter($this->pushEvents(self::PUSH), fn (string $event) => str_starts_with($event, 'cash_'))));

        // Again, and by the owner
        $this->assertSame('no_change', $this->press($this->manager, $token));
        $this->assertSame('no_change', $this->press($this->owner, $token));
        $this->assertSame("Bu pul allaqachon qabul qilingan: 50 000 so'm.", $this->answered());
        $this->assertSame([1, '-50000.00'], [CourierCashHandover::query()->count(), $this->balance()]);
        $this->assertCount(1, array_filter($this->pushEvents(self::PUSH), fn (string $event) => $event === 'cash_received'));
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->proven();
    }

    /** The one who presses second asks whether the money is booked just before the first one books it (CashButtonRaceTest met it once). */
    public function test_a_press_that_is_overtaken_hears_that_the_money_is_taken(): void
    {
        $this->refusedPickup();
        $token = $this->token();
        $first = null;
        DB::listen(function (QueryExecuted $query) use (&$first, $token) {
            if ($first === null && str_contains($query->sql, 'courier_cash_handovers') && in_array($token, $query->bindings, true)) {
                $first = '';
                $first = $this->press($this->owner, $token);
            }
        });
        $second = $this->press($this->manager, $token);
        $this->assertSame(['success', 'no_change'], [$first, $second]);
        $this->assertSame("Bu pul allaqachon qabul qilingan: 50 000 so'm.", $this->answered());
        $this->assertSame([1, '-50000.00'], [CourierCashHandover::query()->count(), $this->balance()]);
    }

    /** The same where the account is busy with the first press until the second one gives up. */
    public function test_a_press_that_waited_in_vain_hears_that_the_money_is_taken(): void
    {
        $this->refusedPickup();
        $desk = app(CashDesk::class);
        $this->mock(CashDesk::class)->shouldReceive('receive')->once()->andReturnUsing(function (CashHandover $request) use ($desk) {
            $desk->receive($request);
            throw new CourierRefusal('Kuryer hisobi band.', 409, 'busy');
        });
        $this->assertSame('no_change', $this->press($this->manager));
        $this->assertSame("Bu pul allaqachon qabul qilingan: 50 000 so'm.", $this->answered());
        $this->assertSame([1, '-50000.00'], [CourierCashHandover::query()->count(), $this->balance()]);
    }

    public function test_nobody_else_takes_money(): void
    {
        $this->refusedPickup();
        $blocked = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $blocked->forceFill(['blocked_at' => now()])->save();
        $strangers = [$this->courier, $this->customer, $this->makeStaff(UserRole::MANAGER, $this->otherBranch), $this->makeStaff(UserRole::OWNER, null, $this->makeStore('Boshqa')), $blocked];
        foreach ($strangers as $i => $who) {
            $who->telegram_id ??= '79999990' . $i;
            $this->assertSame('forbidden', $this->press($who), "{$who->name}");
            $this->assertSame("Sizda kuryerdan pul qabul qilishga ruxsat yo'q!", $this->answered());
        }
        // Taken away after the message was sent
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COURIER_CASH_MANAGE, false);
        $this->assertSame('forbidden', $this->press($this->manager));
        $this->assertSame(0, CourierCashHandover::query()->count());
        $this->assertSame('success', $this->press($this->owner));
    }

    public function test_with_the_flag_off_the_button_does_nothing(): void
    {
        $this->refusedPickup();
        $this->courierApp(false);
        $this->assertSame('invalid_transition', $this->press($this->manager));
        $this->assertStringContainsString('Hisobga hech narsa yozilmadi.', $this->answered());
        $this->assertSame(0, CourierCashHandover::query()->count());
    }

    public function test_another_sum_is_never_booked(): void
    {
        $delivery = $this->refusedPickup();
        $old = $this->token();
        // Nothing in the store's own hooks tells of a new price: the press itself finds it out
        $delivery->order->forceFill(['total_price' => 70000])->saveQuietly();
        $this->assertSame('invalid_transition', $this->press($this->manager, $old));
        $this->assertSame("Summa o'zgardi: endi 70 000 so'm. Yangi tugmani bosing. Hisobga hech narsa yozilmadi.", $this->answered());
        $this->assertSame(0, CourierCashHandover::query()->count());
        $this->assertSame("✅ Pulni oldim: 70 000 so'm", $this->buttons($this->edited())[0]['text']);

        // The old one stays refused, and brings the new one again if the edit was lost; the new one takes the new sum
        $this->forgetMessages();
        $this->assertSame('invalid_transition', $this->press($this->manager, $old));
        $this->assertSame('success', $this->press($this->manager, $this->buttons($this->edited())[0]['callback_data']));
        $this->assertSame('70000.00', (string) CourierCashHandover::query()->sole()->counted_amount);
    }

    public function test_money_that_is_not_due_any_more_is_not_booked(): void
    {
        $delivery = $this->refusedPickup();
        $token = $this->token();
        $this->receive($this->courier, '50000', null, $this->owner)->assertOk();
        $this->assertSame('invalid_transition', $this->press($this->manager, $token));
        $this->assertStringContainsString("pul to'lashi shart emas", $this->answered());
        $this->assertSame(1, CourierCashHandover::query()->count());

        // Canceled meanwhile
        $this->applied($this->phone, 'picked_up', $delivery);
        $other = $this->refusedPickup();
        $token = $this->token();
        $this->setStatus($other->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame('invalid_transition', $this->press($this->manager, $token));
        $this->assertSame(1, CourierCashHandover::query()->count());
    }

    public function test_a_till_that_opened_since_takes_the_money_itself(): void
    {
        $this->refusedPickup();
        $token = $this->token();
        $shift = $this->openTill();
        $this->assertSame('invalid_transition', $this->press($this->manager, $token));
        $this->assertSame('Kassa ochiq: pulni kassada qabul qiling. Hisobga hech narsa yozilmadi.', $this->answered());
        $this->assertSame([], $this->buttons($this->edited()));
        $shift->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        // Closed again: the sweep brings the button back
        $this->artisan('courier:cards-sweep')->assertSuccessful();
        $this->assertSame('success', $this->press($this->manager, $this->buttons($this->edited())[0]['callback_data']));
    }

    public function test_an_expired_button_is_replaced(): void
    {
        $this->refusedPickup();
        $old = $this->token();
        $this->travel(25)->hours();
        $this->assertSame('invalid_transition', $this->press($this->manager, $old));
        $this->assertStringContainsString('Yangi tugmani bosing.', $this->answered());
        $this->assertSame('success', $this->press($this->manager));
    }

    public function test_a_refusal_of_the_desk_is_said_in_plain_words(): void
    {
        $this->refusedPickup();
        $busy = new CourierRefusal("Kuryer hisobi band: birozdan keyin qayta urinib ko'ring.", 409, 'busy');
        $this->mock(CashDesk::class)->shouldReceive('receive')->once()->andThrow($busy);
        $this->assertSame('invalid_transition', $this->press($this->manager));
        $this->assertSame("Kuryer hisobi band: birozdan keyin qayta urinib ko'ring. Hisobga hech narsa yozilmadi.", $this->answered());
        $this->assertNull(TelegramAction::query()->where('token', $this->token())->sole()->used_at, 'the button may be pressed again');
    }

    /** The queue runs the same job again after it was sent: one message, one row. */
    public function test_a_queue_retry_after_a_failure_sends_once(): void
    {
        $delivery = $this->accepted();
        Bus::fake([SendTelegramRequest::class]);
        $this->refuse($delivery);
        $jobs = Bus::dispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => ($job->card['kind'] ?? null) === 'cash_due');
        $this->assertCount(1, $jobs);
        $this->forgetMessages();
        $this->telegramAnswers['sendMessage'] = [502, ['ok' => false, 'description' => 'Bad Gateway']];
        $this->app->call([$jobs->first(), 'handle']);
        $this->assertSame([], $this->remembered());
        $this->telegramAnswers = [];
        $this->app->call([$jobs->first(), 'handle']);
        $this->assertSame(['cash_due'], $this->remembered());
        $this->refuse($delivery);
        $this->assertCount(1, Bus::dispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => ($job->card['kind'] ?? null) === 'cash_due'));
    }

    /** Paid while the message waited in the queue: it is corrected as soon as it is there. */
    public function test_a_message_that_comes_too_late_is_corrected(): void
    {
        $delivery = $this->accepted();
        Bus::fake([SendTelegramRequest::class]);
        $this->refuse($delivery);
        $job = Bus::dispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => ($job->card['kind'] ?? null) === 'cash_due')->first();
        $this->receive($this->courier, '50000')->assertOk();
        app(\App\Domain\Courier\Notify\CashAsks::class)->review($delivery->order_id, \App\Domain\Courier\Enums\TelegramOrderMessageKind::CASH_DUE);
        $this->app->call([$job, 'handle']);
        $this->assertStringContainsString("Kuryer to'lagan", $this->edited()['text']);
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->assertSame([], $this->remembered());
    }
}
