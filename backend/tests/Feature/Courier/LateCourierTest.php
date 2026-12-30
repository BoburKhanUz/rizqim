<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Jobs\SendTelegramRequest;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Services\Auth\PermissionService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Review of K1-S2, M1: the check for a courier who has not left 15 minutes after the assignment, always run as the
 * schedule runs it. A store without the courier app hears of it exactly as before the app: the tests named "with the flag
 * off" also pass on the code of the commit before K1-S2.
 */
class LateCourierTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;
    use ScheduleEntries;

    /** @var list<Event>|null the schedule's own entries for the check */
    private ?array $entries = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpLifecycleStore();
        $this->setUpMessages();
    }

    /** One minute of the schedule. */
    private function tick(): void
    {
        foreach ($this->entries ??= $this->scheduled('CheckUnacceptedAssignmentsJob') as $event) {
            $event->run($this->app);
        }
    }

    /** @return list<string> the chats told, one entry per message */
    private function warned(?Order $order = null): array
    {
        $chats = array_values(array_map(fn (array $message) => (string) $message['chat_id'], array_filter($this->telegram('sendMessage'),
            fn (array $message) => str_contains((string) $message['text'], 'KURYER KECHIKMOQDA') && ($order === null || str_contains((string) $message['text'], $order->short_code)))));
        sort($chats);

        return $chats;
    }

    /** An order with the courier for as long as the test travels from here. */
    private function waiting(array $attributes = []): Order
    {
        return $this->assign($this->deliveryOrder(OrderStatus::READY, $attributes), $this->courier);
    }

    public function test_the_check_is_on_the_schedule_once_for_every_store(): void
    {
        $this->assertSame(['* * * * *'], array_map(fn (Event $event) => $event->expression, $this->scheduled('CheckUnacceptedAssignmentsJob')));
    }

    /** The recipients, the text and the moment of the code before the courier app. */
    public function test_with_the_flag_off_the_managers_of_the_orders_branch_hear_of_it_and_nobody_else(): void
    {
        $second = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $this->makeStaff(UserRole::MANAGER);
        $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $this->makeStaff(UserRole::MANAGER, $this->branch, null, ['telegram_id' => null]);
        $this->makeStaff(UserRole::MANAGER, $this->branch)->forceFill(['blocked_at' => now()])->save();
        $at = now()->setTimezone('Asia/Tashkent')->format('H:i (d.m)');
        $order = $this->waiting();

        $this->travel(899)->seconds();
        $this->tick();
        $this->assertSame([], $this->warned());
        $this->travel(1)->seconds();
        $this->tick();
        $expected = [(string) $this->manager->telegram_id, (string) $second->telegram_id];
        $this->assertSame($expected, $this->warned());
        $message = array_values(array_filter($this->telegram('sendMessage'), fn (array $message) => str_contains((string) $message['text'], 'KECHIKMOQDA')))[0];
        $this->assertSame("⚠️ *KURYER KECHIKMOQDA!*\n\n🔢 *Buyurtma raqami:* #{$order->short_code}\n👤 *Kuryer:* {$this->courier->name}\n"
            . "⏳ *Biriktirilgan vaqt:* {$at}\n\nKuryer buyurtmani 15 daqiqa ichida qabul qilib yo'lga chiqmadi. Iltimos, tekshiring! 🛵", $message['text']);
        $this->assertSame('Markdown', $message['parse_mode']);

        // Every minute for the next two hours: once each
        for ($minute = 0; $minute < 120; $minute++) {
            $this->travel(1)->minutes();
            $this->tick();
        }
        $this->assertSame($expected, $this->warned());
    }

    public function test_with_the_flag_off_nobody_stands_in_for_a_manager_and_a_permission_is_not_asked_for(): void
    {
        // The role lost "assign a courier": the managers of the branch heard of it all the same
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_ASSIGN_COURIER, false);
        [$here, $elsewhere] = [$this->deliveryOrder(OrderStatus::READY), $this->deliveryOrder(OrderStatus::READY, ['branch_id' => $this->otherBranch->id])];
        foreach ([$here, $elsewhere] as $order) {
            $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->courier->id])->assertOk();
        }
        $this->travel(15)->minutes();
        $this->tick();
        // The other branch has no manager: nobody was told, the owner neither
        $this->assertSame([[(string) $this->manager->telegram_id], []], [$this->warned($here), $this->warned($elsewhere)]);
    }

    public function test_with_the_flag_off_an_order_that_left_or_was_given_again_is_counted_from_there(): void
    {
        [$gone, $again] = [$this->waiting(), $this->waiting()];
        $this->travel(10)->minutes();
        $this->setStatus($gone, $this->courier, 'on_the_way')->assertOk();
        $this->assign($again, $this->makeStaff(UserRole::COURIER, $this->branch));
        $this->travel(14)->minutes();
        $this->tick();
        $this->assertSame([], $this->warned());
        $this->travel(1)->minutes();
        $this->tick();
        $this->assertSame([[], [(string) $this->manager->telegram_id]], [$this->warned($gone), $this->warned($again)]);
    }

    /**
     * Why the owner heard it twice: two entries, and between two processes of the scheduler or two workers nothing but the
     * cache says "already asked for" until Telegram has answered. One entry asks once even when that cache is lost.
     */
    public function test_a_minute_of_the_schedule_asks_for_one_message_even_without_a_shared_cache(): void
    {
        $this->courierApp(true);
        $this->settings(['offer_mode' => 'assign']);
        $this->manager->forceFill(['telegram_id' => null])->save();
        $this->waiting();
        $this->travel(15)->minutes();

        Queue::fake([SendTelegramRequest::class]);
        foreach ($this->scheduled('CheckUnacceptedAssignmentsJob') as $event) {
            Cache::flush();
            $event->run($this->app);
        }
        Queue::assertPushed(SendTelegramRequest::class, 1);
    }

    public function test_with_the_app_whoever_may_assign_a_courier_is_told_and_an_offer_is_not_late(): void
    {
        $this->courierApp(true);
        $wide = $this->makeStaff(UserRole::MANAGER);
        $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $this->startShift($this->phone($this->courier))->assertOk();
        $delivery = $this->assigned();
        // Still an offer (as if the clock of offers stood still): it has an end of its own
        $this->travel(16)->minutes();
        $this->tick();
        $this->assertSame([], $this->warned());

        Delivery::query()->whereKey($delivery->id)->update(['state' => 'accepted', 'offer_expires_at' => null, 'accepted_at' => now()]);
        $this->tick();
        $this->tick();
        $this->assertSame([(string) $this->manager->telegram_id, (string) $wide->telegram_id], $this->warned());
    }

    public function test_with_the_app_the_owner_hears_of_it_when_no_manager_can(): void
    {
        $this->courierApp(true);
        $this->settings(['offer_mode' => 'assign']);
        // An invited manager who has not opened the bot yet cannot be told: they are no reason to leave the owner out
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_ASSIGN_COURIER, false);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->dispatchAssign($order, $this->courier, $this->owner);
        // Rows a job must survive: an assignment of somebody who has not the order any more
        $broken = $this->deliveryOrder(OrderStatus::READY);
        $this->dispatchAssign($broken, $this->courier, $this->owner);
        OrderAssignment::query()->where('order_id', $broken->id)->update(['courier_id' => $this->manager->id]);
        $this->travel(16)->minutes();
        $this->tick();
        $this->assertSame([(string) $this->owner->telegram_id], $this->warned());

        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_ASSIGN_COURIER, true);
        $this->manager->forceFill(['telegram_id' => 'temp_1'])->save();
        $next = $this->deliveryOrder(OrderStatus::READY);
        $this->dispatchAssign($next, $this->courier, $this->owner);
        $this->travel(16)->minutes();
        $this->tick();
        $this->assertSame([(string) $this->owner->telegram_id], $this->warned($next));
    }

    /** Review, minor 3: an assignment nobody closed is not looked at for ever, and many are read in parts. */
    public function test_only_the_last_day_is_looked_at_in_parts_and_each_stores_flag_is_read_once(): void
    {
        $other = $this->makeStore('Neighbour');
        $this->courierApp(true, $other);
        $old = $this->waiting();
        $this->travel(1)->hours();
        $orders = [];
        for ($i = 0; $i < 7; $i++) {
            $orders[] = $this->waiting();
        }
        $this->travel(23)->hours();
        $this->travel(1)->seconds();
        config(['courier.late_chunk' => 3]);
        $sql = [];
        DB::listen(function ($query) use (&$sql) { $sql[] = $query->sql; });
        $this->app->forgetScopedInstances();
        $this->tick();

        $this->assertSame([], $this->warned($old));
        foreach ($orders as $order) {
            $this->assertSame([(string) $this->manager->telegram_id], $this->warned($order));
        }
        $this->assertCount(3, array_filter($sql, fn (string $one) => str_starts_with($one, 'select * from "order_assignments"')));
        $this->assertCount(1, array_filter($sql, fn (string $one) => str_contains($one, 'from "features"')));
    }

    public function test_the_check_reads_an_index_of_the_running_assignments_only(): void
    {
        $index = DB::selectOne("select i.indexdef, x.indisvalid from pg_indexes i join pg_index x on x.indexrelid = (i.schemaname || '.' || i.indexname)::regclass where i.schemaname = current_schema() and i.indexname = 'order_assignments_current_index'");
        $this->assertNotNull($index);
        $this->assertStringContainsString('(assigned_at, id) WHERE is_current', $index->indexdef);
        $this->assertTrue((bool) $index->indisvalid);
    }
}
