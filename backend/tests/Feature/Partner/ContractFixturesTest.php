<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\OrderAlertAckReason;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertClock;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Enums\OrderAlertPriority;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Enums\CancelReason;
use App\Enums\OrderType;
use App\Enums\RefundRoute;
use Tests\Support\CourierContract;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H0-S0 and H1-S0: the fixtures themselves (packages/api-spec/fixtures/partner/README.md): exactly the answers and the
 * refusals of docs/PHASE8_PLAN.md 6.2, coded values of the closed lists, whole and consistent rows.
 */
class ContractFixturesTest extends TestCase
{
    /** Every refusal of the waves H0 and H1: [status, reason] (reason null: `data` is an empty object) */
    private const REFUSALS = [
        'app.bootstrap.403.role_not_supported' => [403, 'role_not_supported'],
        'orders.cancel_preview.404.not_found' => [404, 'not_found'],
        'orders.status.409.stale' => [409, 'stale'],
        'orders.status.409.stale_refund' => [409, 'stale'],
        'alerts.ack.404.not_found' => [404, 'not_found'],
        'alerts.ack.422.decision_required' => [422, 'decision_required'],
        'alerts.list.404.not_found' => [404, 'not_found'],
        'alerts.mute.403.device_mismatch' => [403, 'device_mismatch'],
        'away.409.last_listener' => [409, 'last_listener'],
        'error.401.unauthenticated' => [401, null],
        'error.403.forbidden' => [403, null],
        'error.403.partner_app_off' => [403, 'partner_app_off'],
        'error.403.staff_session_not_allowed' => [403, 'staff_session_not_allowed'],
        'error.422.validation' => [422, 'validation'],
        'error.429.too_many_requests' => [429, null],
        'pos_alerts.ack.404.not_found' => [404, 'not_found'],
        'pos_alerts.ack.422.decision_required' => [422, 'decision_required'],
        'subscriptions.update.409.last_listener' => [409, 'last_listener'],
    ];

    private const ANSWERS = [
        'alerts.ack', 'alerts.ack.late', 'alerts.ack.repeated', 'alerts.ack.system', 'alerts.ack.void', 'alerts.list', 'alerts.list.empty', 'alerts.mute',
        'alerts.receipts', 'alerts.receipts.empty', 'alerts.test', 'alerts.test.no_device', 'alerts.test_confirm', 'away.clear', 'away.set', 'away.set.minutes', 'pos_alerts.ack',
        'subscriptions.show', 'subscriptions.show.default', 'subscriptions.update',
        // H1
        'app.bootstrap', 'app.bootstrap.not_ready', 'orders.cancel_preview', 'orders.cancel_preview.balance', 'orders.cancel_preview.manual', 'orders.cancel_preview.mixed',
        'orders.cancel_preview.none', 'orders.cancel_preview.not_allowed', 'orders.cancel_preview.store_own',
    ];

    public function test_there_is_a_fixture_for_every_answer_refusal_event_and_push_and_nothing_else(): void
    {
        $expected = [...self::ANSWERS, ...array_keys(self::REFUSALS), 'event.alert_closed', 'event.alert_opened', 'push.ring', 'push.stop', 'push.test'];
        sort($expected);
        $this->assertSame($expected, PartnerContract::names());
        foreach ($expected as $name) {
            $this->assertSame($name, PartnerContract::fixture($name)['name']);
        }
    }

    public function test_the_envelopes(): void
    {
        foreach (self::ANSWERS as $name) {
            $fixture = PartnerContract::fixture($name);
            $this->assertSame([200, true, 'OK'], [$fixture['status'], $fixture['response']['success'], $fixture['response']['message']], $name);
            $this->assertStringNotContainsString('"data": [', (string) file_get_contents(PartnerContract::dir() . "/{$name}.json"), "{$name}: `data` is an object");
        }
        foreach (self::REFUSALS as $name => [$status, $reason]) {
            $fixture = PartnerContract::fixture($name);
            $this->assertSame($status, $fixture['status'], $name);
            if ($status === 401) {
                continue;
            }
            $this->assertFalse($fixture['response']['success'], $name);
            $this->assertNotSame('', $fixture['response']['message'], $name);
            $this->assertSame($reason, $fixture['response']['data']['reason'] ?? null, $name);
            if ($reason === null) {
                $this->assertStringContainsString('"data": {}', (string) file_get_contents(PartnerContract::dir() . "/{$name}.json"), "{$name}: an empty object, never a list");
            }
        }
    }

    public function test_an_answer_is_one_shape_in_every_state(): void
    {
        foreach (['alerts.ack.late', 'alerts.ack.repeated', 'alerts.ack.system', 'alerts.ack.void', 'pos_alerts.ack'] as $name) {
            PartnerContract::assertMatches('alerts.ack', PartnerContract::response($name));
        }
        PartnerContract::assertMatches('alerts.list', PartnerContract::response('alerts.list.empty'));
        PartnerContract::assertMatches('subscriptions.show', PartnerContract::response('subscriptions.update'));
        PartnerContract::assertMatches('subscriptions.show', PartnerContract::response('subscriptions.show.default'));
        PartnerContract::assertMatches('app.bootstrap', PartnerContract::response('app.bootstrap.not_ready'));
        foreach (PartnerContract::names('orders.cancel_preview') as $name) {
            if (PartnerContract::fixture($name)['status'] === 200) {
                PartnerContract::assertMatches('orders.cancel_preview', PartnerContract::response($name));
            }
        }
    }

    public function test_the_coded_values_are_of_the_closed_lists_and_every_value_the_app_reads_is_shown_once(): void
    {
        $lists = [
            'kind' => OrderAlertKind::cases(), 'state' => OrderAlertState::cases(), 'ack_via' => OrderAlertAckVia::cases(), 'ack_reason' => OrderAlertAckReason::cases(),
            'clock' => OrderAlertClock::cases(), 'priority' => OrderAlertPriority::cases(), 'mode' => OrderAlertMode::cases(),
            'refund' => RefundRoute::cases(),
        ];
        // `kind` is also the part of a refund (H1), a list of its own
        $refunds = array_merge(...array_map(fn (string $name) => array_column(PartnerContract::response($name)['data']['refunds'] ?? [], 'kind'), PartnerContract::names('orders.cancel_preview')));
        $this->assertEqualsCanonicalizing(['balance', 'provider_auto', 'manual', 'store_own'], array_values(array_unique($refunds)));
        $api = array_filter(PartnerContract::names(), fn (string $name) => !str_starts_with($name, 'push.'));
        foreach ($lists as $key => $cases) {
            $found = [];
            foreach ($api as $name) {
                if ($key === 'kind' && str_starts_with($name, 'orders.')) {
                    continue;
                }
                array_push($found, ...CourierContract::pluck(PartnerContract::fixture($name), $key));
            }
            $found = array_values(array_unique(array_filter($found, fn ($value) => $value !== null)));
            $values = array_column($cases, 'value');
            $this->assertSame([], array_values(array_diff($found, $values)), $key);
            if (in_array($key, ['kind', 'state', 'clock', 'priority', 'mode', 'refund'], true)) {
                $this->assertEqualsCanonicalizing($values, $found, "{$key}: every value is in some fixture");
            }
        }
        foreach (CourierContract::pluck(PartnerContract::response('alerts.list'), 'type') as $type) {
            $this->assertNotNull(OrderType::tryFrom($type));
        }
    }

    public function test_an_ack_says_who_when_and_how_together_or_not_at_all(): void
    {
        foreach (['alerts.ack', 'alerts.ack.late', 'alerts.ack.repeated', 'alerts.ack.system', 'alerts.ack.void', 'pos_alerts.ack'] as $name) {
            $data = PartnerContract::response($name)['data'];
            $this->assertSame($data['acked_at'] === null, $data['ack_via'] === null, $name);
            $this->assertSame($data['acked_at'] === null, $data['ack_reason'] === null, $name);
            $this->assertSame($data['state'] === 'void', $data['acked_at'] === null, $name);
            if ($data['ack_reason'] !== null) {
                $this->assertTrue(OrderAlertAckReason::from($data['ack_reason'])->fits(OrderAlertKind::SEEN), $name);
            }
        }
    }

    public function test_an_open_alert_carries_what_an_open_app_needs_to_ring_on_time(): void
    {
        foreach (['alerts.list', 'alerts.list.empty'] as $name) {
            $data = PartnerContract::response($name)['data'];
            $this->assertSame(['alerts', 'server_time'], array_keys($data), $name);
            foreach ($data['alerts'] as $alert) {
                $this->assertGreaterThanOrEqual($alert['started_at'], $alert['phone_ring_at'], $name);
                $this->assertGreaterThan($alert['phone_ring_at'], $alert['ring_until'], $name);
            }
        }
        // The till was given the first 15 seconds of one of them
        $first = PartnerContract::response('alerts.list')['data']['alerts'][0];
        $this->assertSame(['2027-01-15T08:00:00.000Z', '2027-01-15T08:00:15.000Z'], [$first['started_at'], $first['phone_ring_at']]);
    }

    public function test_a_cancel_preview_adds_up_and_asks_to_hold_exactly_when_money_goes_back(): void
    {
        $order = array_flip(['none', 'balance', 'provider_auto', 'manual', 'store_own']);
        foreach (PartnerContract::names('orders.cancel_preview') as $name) {
            $fixture = PartnerContract::fixture($name);
            if ($fixture['status'] !== 200) {
                continue;
            }
            $data = $fixture['response']['data'];
            $sum = array_reduce($data['refunds'], fn (string $sum, array $part) => bcadd($sum, $part['amount'], 2), '0.00');
            $this->assertSame($data['paid_amount'], $sum, $name);
            $this->assertSame($data['refunds'] !== [], $data['hold_required'], $name);
            $worst = array_reduce(array_column($data['refunds'], 'kind'), fn (string $worst, string $kind) => $order[$kind] > $order[$worst] ? $kind : $worst, 'none');
            $this->assertSame($worst, $data['refund'], $name);
            $this->assertSame($data['allowed'], $data['reasons'] !== [], $name);
            foreach ($data['reasons'] as $reason) {
                $this->assertSame($reason['label'], CancelReason::from($reason['value'])->label(), $name);
                $this->assertContains($reason['value'], CancelReason::staffValues(), $name);
            }
            $this->assertNotSame('', $data['text'], $name);
        }
    }

    public function test_every_time_has_a_zone_and_the_servers_have_milliseconds_and_nothing_is_of_the_customer(): void
    {
        foreach (PartnerContract::names() as $name) {
            $fixture = PartnerContract::fixture($name);
            $times = [];
            array_walk_recursive($fixture, function ($value, $key) use (&$times) {
                if (is_string($key) && (str_ends_with($key, '_at') || in_array($key, ['until', 'away_until', 'ring_until', 'server_time'], true)) && $value !== null) {
                    $times[$key][] = $value;
                }
            });
            foreach ($times as $key => $values) {
                foreach ($values as $value) {
                    $this->assertMatchesRegularExpression('/^2027-01-\d\dT\d\d:\d\d:\d\d\.\d{3}(Z|[+-]\d\d:\d\d)$/', $value, "{$name}: {$key}");
                }
            }
            $this->assertDoesNotMatchRegularExpression('/998\d{9}|"phone"\s*:|customer(?!_request")|address/', (string) file_get_contents(PartnerContract::dir() . "/{$name}.json"), $name);
        }
    }
}
