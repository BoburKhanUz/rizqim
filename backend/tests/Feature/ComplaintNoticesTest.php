<?php

namespace Tests\Feature;

use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Jobs\SendPushNotification;
use App\Models\Complaint;
use App\Models\ComplaintReply;
use App\Models\Device;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\AdminOrders\AdminOrdersFixtures;
use Tests\TestCase;

/**
 * L wave: a complaint reaches the store (its order chat, the managers, the partner app), its answer and its resolution
 * reach the customer (Telegram, the app's push, the feed in true words), and nobody hears of their own tap.
 */
class ComplaintNoticesTest extends TestCase
{
    use AdminOrdersFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        config(['services.telegram.bot_token' => '1:test']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        // Only the pushes stay in the queue: the messages of the bot are "sent" to the fake above
        Queue::fake([SendPushNotification::class]);
        $this->mock(\App\Services\Push\FcmClient::class)->shouldReceive('isConfigured')->andReturn(true);
        $this->manager->forceFill(['telegram_id' => '777001'])->save();
        $this->owner->forceFill(['telegram_id' => '777002'])->save();
        $this->customer->forceFill(['telegram_id' => '555001'])->save();
    }

    /** @return list<string> */
    private function sentTo(string $chat): array
    {
        return array_values(collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())
            ->filter(fn ($data) => (string) ($data['chat_id'] ?? '') === $chat)->pluck('text')->all());
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user->refresh(), 'sanctum');
    }

    private function file(string $text = 'Ovqat kelmadi'): Complaint
    {
        $order = $this->makeOrder(OrderStatus::DELIVERED);
        $id = $this->as($this->customer)->postJson('/api/v1/complaints', ['order_id' => $order->id, 'type' => 'ORDER_NOT_RECEIVED', 'description' => $text])->assertCreated()->json('data.id');

        return Complaint::findOrFail($id);
    }

    private function device(User $user, DeviceType $type): Device
    {
        return Device::create(['user_id' => $user->id, 'store_id' => $user->store_id, 'type' => $type, 'name' => 'Telefon', 'fingerprint' => 'fp-' . $user->id . $type->value, 'push_token' => 'tok-' . $user->id . $type->value]);
    }

    /** @return list<array{title: string, message: string, type: string}> */
    private function feed(User $user): array
    {
        return array_map(fn (array $item) => array_intersect_key($item, array_flip(['title', 'message', 'type'])), $this->as($user)->getJson('/api/v1/notifications')->assertOk()->json('data.items'));
    }

    public function test_the_store_hears_of_a_new_complaint(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => '-100500'])->save();
        $phone = $this->device($this->manager, DeviceType::PARTNER_MOBILE);

        $complaint = $this->file("Somsa *sovuq*_ keldi");
        $code = $complaint->order->short_code;

        foreach (['-100500', '777001'] as $chat) {
            $this->assertCount(1, $this->sentTo($chat), $chat);
            $this->assertStringContainsString("#{$code}", $this->sentTo($chat)[0]);
            $this->assertStringContainsString("Somsa *sovuq*_ keldi", $this->sentTo($chat)[0]);
        }
        // A manager heard it: the owner is not told as well, as with a new order's card
        $this->assertSame([], $this->sentTo('777002'));
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->deviceId === $phone->id && $job->content->data['type'] === 'complaint' && str_contains($job->content->body, $code));
        $this->assertSame('Yangi shikoyat', $this->feed($this->manager)[0]['title']);
        $this->assertStringContainsString("#{$code}", $this->feed($this->manager)[0]['message']);
        // The customer hears nothing of what they have just sent
        $this->assertSame([], $this->sentTo('555001'));
        $this->assertSame([], $this->feed($this->customer));
    }

    public function test_the_owner_hears_when_no_manager_may_read_the_orders(): void
    {
        $this->manager->update(['role' => 'cook']);
        $this->file();
        $this->assertCount(1, $this->sentTo('777002'));
        $this->assertSame([], $this->sentTo('777001'));
    }

    public function test_a_complaint_is_filed_when_nobody_can_be_told(): void
    {
        $this->mock(\App\Services\Notifications\NotificationRouter::class)->shouldReceive('withoutBlocked')->andThrow(new \RuntimeException('down'));
        $this->file();
        $this->assertSame(1, Complaint::count());
    }

    public function test_the_customer_hears_the_stores_answer_and_not_their_own_tap(): void
    {
        $phone = $this->device($this->customer, DeviceType::CUSTOMER_MOBILE);
        $complaint = $this->file();
        $this->as($this->manager)->postJson("/api/v1/complaints/{$complaint->id}/reply", ['reply' => 'Uzr, hozir yuboramiz'])->assertOk();

        $this->assertCount(1, $this->sentTo('555001'));
        $this->assertStringContainsString('Uzr, hozir yuboramiz', $this->sentTo('555001')[0]);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->deviceId === $phone->id && $job->content->data['type'] === 'complaint' && str_contains($job->content->body, 'Uzr, hozir yuboramiz'));
        $feed = $this->feed($this->customer);
        $this->assertCount(1, $feed);
        $this->assertSame('Shikoyatga javob ✍️', $feed[0]['title']);
        $this->assertStringContainsString($complaint->order->short_code, $feed[0]['message']);

        // The same answer again (a second tap) is no news; the customer's own step neither
        $this->as($this->manager)->postJson("/api/v1/complaints/{$complaint->id}/reply", ['reply' => 'Uzr, hozir yuboramiz'])->assertOk();
        $this->as($this->customer)->postJson("/api/v1/complaints/{$complaint->id}/escalate")->assertOk();
        $this->assertCount(1, $this->sentTo('555001'));
        $this->assertCount(1, $this->feed($this->customer));
    }

    public function test_the_customer_hears_that_rizqim_resolved_it(): void
    {
        $complaint = $this->file();
        $boss = $this->confirmedSession($this->makeMember());
        $this->adminJson('POST', "/complaints/{$complaint->uuid}/resolve", $boss, ['note' => 'Pul qaytarildi'])->assertOk();

        $this->assertCount(1, $this->sentTo('555001'));
        $this->assertStringContainsString('Pul qaytarildi', $this->sentTo('555001')[0]);
        $this->assertSame('Shikoyatingiz hal qilindi ✅', $this->feed($this->customer)[0]['title']);
        $this->assertSame('Pul qaytarildi', $this->as($this->customer)->getJson('/api/v1/complaints')->json('data.0.resolution_comment'));
    }

    public function test_a_customer_without_telegram_is_answered_in_the_app(): void
    {
        $this->customer->forceFill(['telegram_id' => null])->save();
        $phone = $this->device($this->customer, DeviceType::CUSTOMER_MOBILE);
        $complaint = $this->file();
        $support = $this->signIn($this->makeMember(PlatformRole::SUPPORT));

        $this->assertTrue($this->adminJson('GET', "/complaints/{$complaint->uuid}", $support)->assertOk()->json('data.actions.reply'));
        $this->adminJson('POST', "/complaints/{$complaint->uuid}/reply", $support, ['text' => 'Uzr, 20 000 qaytaramiz'])->assertOk()
            ->assertJsonPath('data.support_status', 'answered')->assertJsonPath('data.replies.0.channel', 'app');

        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->deviceId === $phone->id && str_contains($job->content->body, 'Uzr, 20 000 qaytaramiz'));
        $this->assertStringContainsString('RIZQIM', $this->feed($this->customer)[0]['message']);
        $mine = $this->as($this->customer)->getJson('/api/v1/complaints')->assertOk()->json('data.0');
        $this->assertSame(['Uzr, 20 000 qaytaramiz'], array_column($mine['replies'], 'body'));
        // What the team wrote, never who of them wrote it; the store does not see that conversation
        $this->assertSame(['id', 'body', 'created_at'], array_keys($mine['replies'][0]));
        $this->assertArrayNotHasKey('replies', $this->as($this->manager)->getJson('/api/v1/complaints')->json('data.0'));
    }

    public function test_an_answer_by_telegram_is_read_in_the_app_too(): void
    {
        $phone = $this->device($this->customer, DeviceType::CUSTOMER_MOBILE);
        $complaint = $this->file();
        $support = $this->signIn($this->makeMember(PlatformRole::SUPPORT));
        $this->adminJson('POST', "/complaints/{$complaint->uuid}/reply", $support, ['text' => 'Tekshiryapmiz'])->assertOk()->assertJsonPath('data.replies.0.channel', 'telegram');

        $this->assertCount(1, $this->sentTo('555001'));
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->deviceId === $phone->id);
        $this->assertSame(['Tekshiryapmiz'], array_column($this->as($this->customer)->getJson('/api/v1/complaints')->json('data.0.replies'), 'body'));
        $this->assertSame(1, NotificationLog::where('user_id', $this->customer->id)->count());
        $this->assertSame(1, ComplaintReply::count());
    }

    public function test_the_list_can_be_only_what_waits_for_the_store(): void
    {
        $waiting = $this->file();
        $this->file()->update(['status' => 'owner_replied', 'reply' => 'Uzr']);
        $this->assertSame([$waiting->id], array_column($this->as($this->manager)->getJson('/api/v1/complaints?status=pending')->assertOk()->json('data'), 'id'));
        $this->assertCount(2, $this->as($this->manager)->getJson('/api/v1/complaints')->json('data'));
    }

    public function test_the_staff_feed_names_the_new_order(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        NotificationLog::create(['user_id' => $this->manager->id, 'order_id' => $order->id, 'type' => 'telegram_manager_new_order', 'status' => 'sent', 'sent_at' => now()]);
        $this->assertStringContainsString("#{$order->short_code}", $this->feed($this->manager)[0]['message']);
    }

    public function test_the_team_writes_to_a_customer_without_telegram_through_the_app(): void
    {
        $this->customer->forceFill(['telegram_id' => null])->save();
        $order = $this->makeOrder(OrderStatus::ACCEPTED);
        $boss = $this->confirmedSession($this->makeMember());
        $write = fn () => $this->adminJson('POST', "/orders/{$order->uuid}/message", $boss, ['to' => 'customer', 'text' => 'Kuryer 10 daqiqada boradi', 'reason' => 'Kechikish']);
        $this->assertFalse($this->adminJson('GET', "/orders/{$order->uuid}", $boss)->json('data.actions.message_customer'));
        $write()->assertStatus(422)->assertJsonPath('code', 'no_recipient');

        $phone = $this->device($this->customer, DeviceType::CUSTOMER_MOBILE);
        $this->assertTrue($this->adminJson('GET', "/orders/{$order->uuid}", $boss)->json('data.actions.message_customer'));
        $write()->assertOk();
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->deviceId === $phone->id && $job->content->body === 'Kuryer 10 daqiqada boradi');
    }

    /** L review, D9: RIZQIM's closing words belong to a closed complaint: a reopened one is not "resolved" any more */
    public function test_a_reopened_complaint_does_not_show_its_old_resolution(): void
    {
        $complaint = $this->file();
        $boss = $this->confirmedSession($this->makeMember());
        $said = fn () => $this->as($this->customer)->getJson('/api/v1/complaints')->assertOk()->json('data.0');
        $this->adminJson('POST', "/complaints/{$complaint->uuid}/resolve", $boss, ['note' => 'Pul qaytarildi'])->assertOk();
        $this->assertSame(['closed', 'Pul qaytarildi'], [$said()['status'], $said()['resolution_comment']]);

        $this->adminJson('PATCH', "/complaints/{$complaint->uuid}", $boss, ['support_status' => 'in_progress'])->assertOk();
        $this->assertSame(['in_review', null], [$said()['status'], $said()['resolution_comment']]);
        // The team still reads what was said, and closing it again says it anew
        $this->assertSame('Pul qaytarildi', $complaint->fresh()->resolution_comment);
        $this->adminJson('POST', "/complaints/{$complaint->uuid}/resolve", $boss, ['note' => 'Keshbek berildi'])->assertOk();
        $this->assertSame('Keshbek berildi', $said()['resolution_comment']);
    }
}
