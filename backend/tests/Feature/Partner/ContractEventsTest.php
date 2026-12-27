<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\OrderAlertAckReason;
use App\Domain\Partner\Enums\OrderAlertPushEvent;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Enums\OrderAlertStopReason;
use App\Domain\Partner\Events\OrderAlertBroadcast;
use App\Domain\Partner\Events\OrderAlertClosed;
use App\Domain\Partner\Events\OrderAlertOpened;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Models\OrderAlert;
use App\Events\Broadcast\OrderBroadcast;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Carbon;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H0-S0 (docs/PHASE8_PLAN.md 6.3; partner/mobile/ALERT_NOTES.md "Server contract"): the live events and the push
 * data of the alarm are the fixtures', inside the limits the phone's own parser holds (AlertPayload.kt).
 */
class ContractEventsTest extends TestCase
{
    public function test_the_events_carry_the_payload_of_their_fixture_on_its_channels(): void
    {
        $order = '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0001';
        $alert = (new OrderAlert)->forceFill(['id' => 5012, 'store_id' => 7, 'branch_id' => 12, 'state' => OrderAlertState::RINGING, 'version' => 1]);
        $events = [
            'event.alert_closed' => new OrderAlertClosed((clone $alert)->forceFill(['state' => OrderAlertState::ACKED, 'version' => 2]), $order),
            'event.alert_opened' => new OrderAlertOpened($alert, $order),
        ];
        $this->assertSame(array_keys($events), PartnerContract::names('event.'));

        foreach ($events as $name => $event) {
            $fixture = PartnerContract::fixture($name);
            $this->assertSame($fixture['event'], $event->broadcastAs(), $name);
            $this->assertSame($fixture['data'], $event->broadcastWith(), $name);
            $this->assertSame($fixture['channels'], array_map(fn (PrivateChannel $channel) => $channel->name, $event->broadcastOn()), $name);
            // A hint like every other of this API: queued on `broadcasts`, after commit, once, never failing the request
            foreach ([OrderAlertBroadcast::class, ShouldBroadcast::class, ShouldDispatchAfterCommit::class, ShouldRescue::class] as $contract) {
                $this->assertInstanceOf($contract, $event);
            }
            $this->assertSame([OrderBroadcast::QUEUE, 1], [$event->broadcastQueue(), $event->tries]);
        }

        $storeWide = new OrderAlertOpened((clone $alert)->forceFill(['branch_id' => null]), $order);
        $this->assertSame(['private-store.7'], array_map(fn (PrivateChannel $channel) => $channel->name, $storeWide->broadcastOn()));
    }

    public function test_every_push_event_has_its_fixture_with_its_ttl_and_keys_inside_the_phones_limits(): void
    {
        $names = array_map(fn (OrderAlertPushEvent $event) => "push.{$event->value}", OrderAlertPushEvent::cases());
        sort($names);
        $this->assertSame($names, PartnerContract::names('push.'));
        // The keys AlertPayload.kt and the plan know; nothing of the customer
        $known = ['type', 'event', 'alert_id', 'seq', 'order_uuid', 'short_code', 'store_id', 'branch_id', 'kind', 'title', 'body', 'sent_at', 'reason'];

        foreach (OrderAlertPushEvent::cases() as $event) {
            $fixture = PartnerContract::fixture("push.{$event->value}");
            $data = $fixture['data'];
            $this->assertSame(['priority' => OrderAlertPushEvent::PRIORITY, 'ttl_s' => $event->ttl()], $fixture['android'], $event->value);
            $this->assertSame([OrderAlertPushEvent::TYPE, $event->value], [$data['type'], $data['event']]);
            $this->assertSame(array_merge(['type', 'event'], $event->keys()), array_keys($data), $event->value);
            $this->assertSame([], array_diff(array_keys($data), $known));
            foreach ($data as $key => $value) {
                $this->assertIsString($value, "{$event->value}.{$key}: FCM data values are strings");
            }
            $this->assertLessThanOrEqual(OrderAlertPushEvent::TITLE_MAX, mb_strlen($data['title']));
            $this->assertLessThanOrEqual(OrderAlertPushEvent::BODY_MAX, mb_strlen($data['body']));
            $patterns = ['alert_id' => '/^[1-9]\d{0,18}$/', 'seq' => '/^[1-9]\d{0,14}$/', 'kind' => '/^[a-z_]{1,32}$/', 'reason' => '/^[a-z_]{1,32}$/', 'sent_at' => '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/'];
            foreach (array_intersect_key($patterns, $data) as $key => $pattern) {
                $this->assertMatchesRegularExpression($pattern, $data[$key], "{$event->value}.{$key}");
            }
        }
        // Final decision of the contract review: a push passes through Google and lies on a lock screen. No sum in it
        foreach (PartnerContract::names('push.') as $name) {
            $data = PartnerContract::fixture($name)['data'];
            $this->assertDoesNotMatchRegularExpression("/so['’ʻ`]?m\b|сум|\bUZS\b|\d[\d ]*\d{3}\b/iu", $data['title'] . ' ' . $data['body'], "{$name}: an amount");
        }
        $this->assertSame([30, 60, 30], [OrderAlertPushEvent::RING->ttl(), OrderAlertPushEvent::STOP->ttl(), OrderAlertPushEvent::TEST->ttl()]);

        // A test's seq is the moment it was sent, in epoch milliseconds
        $test = PartnerContract::fixture('push.test')['data'];
        $this->assertSame($test['seq'], (string) Carbon::parse($test['sent_at'])->getTimestampMs());
    }

    public function test_a_closed_alert_says_why_the_phones_go_quiet(): void
    {
        $of = fn (OrderAlertState $state, ?OrderAlertAckReason $ack = null) => OrderAlertStopReason::of($state, $ack)?->value;
        $this->assertNull($of(OrderAlertState::RINGING));
        foreach (OrderAlertAckReason::cases() as $reason) {
            $this->assertSame($reason->value, $of(OrderAlertState::ACKED, $reason));
        }
        $this->assertSame('canceled', $of(OrderAlertState::VOID));
        $this->assertSame('expired', $of(OrderAlertState::EXPIRED));
        $this->assertContains(PartnerContract::fixture('push.stop')['data']['reason'], array_column(OrderAlertStopReason::cases(), 'value'));
    }

    public function test_a_time_is_iso_8601_in_utc_with_milliseconds(): void
    {
        $time = Carbon::parse('2027-01-15T13:00:15.250+05:00');
        $this->assertSame('2027-01-15T08:00:15.250Z', PartnerTime::iso($time));
        $this->assertSame('+05:00', $time->format('P'), 'the caller\'s time is left alone');
        $this->assertNull(PartnerTime::isoOrNull(null));
    }
}
