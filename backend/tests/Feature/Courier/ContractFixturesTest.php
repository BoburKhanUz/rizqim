<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\CourierShiftState;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\EndShiftWithCash;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Enums\OfferMode;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Pos\Releases\AppReleaseState;
use App\Enums\CancelReason;
use App\Enums\Permission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S0: the fixtures of packages/api-spec/fixtures/courier/ are a closed world: one file per answer and per
 * refusal reason of the plan (7.2, 7.3), every Delivery of the one shape, every coded value one of the PHP enum's,
 * money and time in the one format, and never a confirmation code. Seven agents build against these files; a file
 * that drifts from the code fails here.
 */
class ContractFixturesTest extends TestCase
{
    /** Every refusal the plan names for a K1 route (7.2, 7.3) and the common ones: file => HTTP status */
    private const REFUSALS = [
        'error.400.idempotency_key_required' => 400, 'error.401.unauthenticated' => 401, 'error.403.courier_app_off' => 403,
        'error.403.not_courier' => 403, 'error.403.forbidden' => 403, 'error.404.not_found' => 404, 'error.422.validation' => 422, 'error.426.app_outdated' => 426,
        'error.429.too_many_requests' => 429, 'error.501.not_implemented' => 501,
        'courier.shift_start.409.shift_on_other_device' => 409,
        'courier.shift_start.422.notifications_required' => 422, 'courier.shift_start.422.tracking_required' => 422,
        'courier.shift_start.426.app_outdated' => 426,
        'courier.shift_end.409.active_deliveries' => 409, 'courier.shift_end.409.cash_in_hand' => 409,
        'courier.delivery.404.not_found' => 404, 'courier.accept.409.offer_expired' => 409, 'courier.accept.409.not_assigned' => 409,
        'courier.decline.403.decline_disabled' => 403, 'courier.decline.409.already_picked_up' => 409, 'courier.decline.409.not_assigned' => 409,
        'courier.sync.403.device_mismatch' => 403, 'courier.sync.403.device_invalid' => 403, 'courier.sync.422.validation' => 422,
        'dispatch.shift_end.409.active_deliveries' => 409, 'dispatch.shift_end.404.not_found' => 404,
        'dispatch.reassign.422.courier_unavailable' => 422, 'dispatch.reassign.409.final_state' => 409,
        'dispatch.pickup.409.cash_limit' => 409, 'dispatch.pickup.409.not_ready' => 409, 'dispatch.release.409.already_picked_up' => 409,
        'dispatch.resolve_failure.409.not_failed' => 409, 'dispatch.resolve_failure.409.already_returned' => 409,
        'dispatch.resolve_failure.403.forbidden' => 403, 'dispatch.delivery.409.version_conflict' => 409,
        'dispatch.override_confirm.409.final_state' => 409, 'dispatch.returned.409.invalid_state' => 409, 'dispatch.returned.422.decision_not_allowed' => 422,
        'dispatch.delivery.404.not_found' => 404, 'dispatch.issues.403.forbidden' => 403,
        'dispatch.issue_resolve.422.decision_not_allowed' => 422, 'dispatch.issue_resolve.409.already_resolved' => 409,
        'dispatch.issue_resolve.404.not_found' => 404,
        // K2-S0 (docs/PHASE7_K2_PLAN.md 2.2)
        'dispatch.cash.404.not_found' => 404, 'dispatch.cash_charge.409.already_charged' => 409, 'dispatch.cash_non_cash.409.already_reversed' => 409,
        'dispatch.cash_non_cash.422.not_collected' => 422, 'dispatch.cash_payout.422.exceeds_credit' => 422,
        'dispatch.cash_receive.409.busy' => 409, 'dispatch.cash_receive.422.exceeds_due' => 422,
        'dispatch.cash_receive.422.nothing_to_hand_over' => 422, 'dispatch.cash_receive.422.self_receive' => 422,
        'dispatch.earnings_paid.409.already_paid' => 409, 'dispatch.earnings_paid.409.earnings_changed' => 409, 'dispatch.earnings_paid.422.self_pay' => 422,
        'dispatch.earnings_unpaid.409.earnings_changed' => 409, 'dispatch.earnings_unpaid.409.not_paid' => 409, 'dispatch.earnings_unpaid.422.self_pay' => 422,
        'dispatch.cash_shortage.422.exceeds_balance' => 422, 'order.status.409.cash_limit' => 409,
        'pos.courier_cash_payout.409.not_enough_cash' => 409, 'pos.courier_cash_payout.422.exceeds_credit' => 422,
        'pos.courier_cash_receive.403.approval_required' => 403, 'pos.courier_cash_receive.409.busy' => 409,
        'pos.courier_cash_receive.409.shift_closed' => 409, 'pos.courier_cash_receive.422.exceeds_due' => 422,
        'pos.courier_cash_receive.422.nothing_to_hand_over' => 422, 'pos.courier_cash_receive.422.self_receive' => 422,
        // K3-S0 (docs/PHASE7_PLAN.md "K3-S0 da aniqlangan")
        'courier.locations.401.ingest_invalid' => 401, 'courier.locations.413.payload_too_large' => 413, 'courier.locations.429.too_many_requests' => 429,
        'courier.locations.503.geo_unavailable' => 503, 'courier.locations.503.server_busy' => 503, 'order.tracking.404.not_found' => 404,
    ];

    /** Refusals whose body carries no `data.reason`: the API's own bodies of today */
    private const WITHOUT_REASON = ['error.401.unauthenticated', 'error.403.forbidden', 'error.429.too_many_requests', 'dispatch.resolve_failure.403.forbidden', 'dispatch.issues.403.forbidden',
        // nginx's own (docker/nginx.conf): `error` instead of `data`
        'courier.locations.429.too_many_requests', 'courier.locations.503.server_busy'];

    public function test_every_file_is_well_formed_and_named_after_itself(): void
    {
        $names = CourierContract::names();
        $this->assertGreaterThanOrEqual(90, count($names));
        $this->assertFileExists(CourierContract::dir() . '/README.md');

        foreach ($names as $name) {
            $fixture = CourierContract::fixture($name);
            $this->assertSame($name, $fixture['name']);
            if (str_starts_with($name, 'event.')) {
                $this->assertSame(['name', 'channels', 'event', 'data'], array_slice(array_keys($fixture), 0, 4), $name);
            } elseif (str_starts_with($name, 'push.')) {
                $this->assertSame(['name', 'channel_id', 'ttl_s', 'data'], array_slice(array_keys($fixture), 0, 4), $name);
            } else {
                $this->assertSame(['name', 'request', 'status', 'response'], array_slice(array_keys($fixture), 0, 4), $name);
                $this->assertSame(['method', 'path', 'query', 'headers', 'body'], array_keys($fixture['request']), $name);
                $this->assertMatchesRegularExpression(str_starts_with($name, 'pos.') ? '#^/api/v1/pos/#' : (str_starts_with($name, 'order.') ? '#^/api/v1/orders/#' : '#^/api/v1/(courier|dispatch)/#'), $fixture['request']['path'], $name);
                // A status in the name is the file's status; without one it is a 200
                $this->assertSame(preg_match('/\.([45]\d\d)\./', $name, $m) === 1 ? (int) $m[1] : 200, $fixture['status'], $name);
            }
        }
    }

    /**
     * An answer without data is the JSON object `{}`, never `[]`: a Dart or TypeScript client reading a map must not
     * meet a list. PHP decodes both to an empty array, so the file's own text is read (build it with `(object) []`).
     */
    public function test_an_answer_without_data_is_an_empty_object(): void
    {
        foreach (['courier.decline', 'error.403.forbidden', 'error.429.too_many_requests', 'dispatch.issues.403.forbidden', 'dispatch.resolve_failure.403.forbidden'] as $name) {
            $raw = (string) file_get_contents(CourierContract::dir() . "/{$name}.json");
            $this->assertMatchesRegularExpression('/"data":\s*\{\s*\}/', $raw, "{$name}: data must be {}");
        }
        foreach (CourierContract::names() as $name) {
            $raw = (string) file_get_contents(CourierContract::dir() . "/{$name}.json");
            // Review m21: a refusal too. `data` is never an empty list, in no answer of these routes
            $this->assertDoesNotMatchRegularExpression('/"data":\s*\[\s*\]/', $raw, "{$name}: data is an object, never []");
        }
    }

    public function test_every_refusal_of_the_plan_has_its_file_and_names_its_reason(): void
    {
        $refusals = array_values(array_filter(CourierContract::names(), fn (string $name) => preg_match('/\.[45]\d\d\./', $name) === 1));
        $expected = array_keys(self::REFUSALS);
        sort($expected);
        $this->assertSame($expected, $refusals);

        foreach (self::REFUSALS as $name => $status) {
            $fixture = CourierContract::fixture($name);
            $this->assertSame($status, $fixture['status'], $name);
            if (in_array($name, self::WITHOUT_REASON, true)) {
                $this->assertArrayNotHasKey('reason', (array) ($fixture['response']['data'] ?? []), $name);

                continue;
            }
            $this->assertFalse($fixture['response']['success'], $name);
            $this->assertNotSame('', $fixture['response']['message'], $name);
            // The file is named after the reason it holds
            $this->assertSame(substr($name, strrpos($name, '.') + 1), $fixture['response']['data']['reason'], $name);
        }

        // What a refusal carries besides its reason (7.2, 7.3)
        $this->assertTrue(CourierContract::response('courier.shift_start.409.shift_on_other_device')['data']['takeover']);
        $this->assertSame(['uuid', 'order_code', 'state'], array_keys(CourierContract::response('courier.shift_end.409.active_deliveries')['data']['deliveries'][0]));
        $this->assertSame(['reason', 'balance'], array_keys(CourierContract::response('courier.shift_end.409.cash_in_hand')['data']));
        // K2: whose cash, and for which delivery: the page receives it and tries again
        foreach (['dispatch.pickup.409.cash_limit' => false, 'order.status.409.cash_limit' => true] as $name => $assignFirst) {
            $data = CourierContract::response($name)['data'];
            $this->assertSame(['reason', 'due', 'assign_first', 'delivery_uuid', 'courier_id'], array_keys($data), $name);
            $this->assertSame($assignFirst, $data['assign_first'], $name);
            // The delivery this very move made is gone with it: no uuid that leads to a 404
            $assignFirst ? $this->assertNull($data['delivery_uuid'], $name) : $this->assertIsString($data['delivery_uuid'], $name);
        }
        // K2: what is too much names the most there is
        foreach (self::REFUSALS as $name => $status) {
            if (preg_match('/\.(exceeds_\w+)$/', $name) === 1) {
                $this->assertSame(['reason', 'max'], array_keys(CourierContract::response($name)['data']), $name);
            }
        }
        $this->assertSame(['reason', 'expected_cash'], array_keys(CourierContract::response('pos.courier_cash_payout.409.not_enough_cash')['data']));
        $this->assertSame(['reason', 'permission'], array_keys(CourierContract::response('pos.courier_cash_receive.403.approval_required')['data']));
        $this->assertSame(['reason', 'decisions'], array_keys(CourierContract::response('dispatch.issue_resolve.422.decision_not_allowed')['data']));
        $this->assertSame(['reason', 'current', 'minimum', 'url', 'courier'], array_keys(CourierContract::response('error.426.app_outdated')['data']));
        // Review M6: the delivery moved since the staff's page read it: the current version and state come back
        $this->assertSame(['reason', 'version', 'state'], array_keys(CourierContract::response('dispatch.delivery.409.version_conflict')['data']));
        // Review M8: the shift is open on another device: the app keeps its queue and offers to move the shift here
        $this->assertSame(['reason' => 'device_mismatch', 'takeover' => true], CourierContract::response('courier.sync.403.device_mismatch')['data']);
        $this->assertSame(['reason' => 'device_invalid'], CourierContract::response('courier.sync.403.device_invalid')['data']);
    }

    /**
     * Why a shift does not start: one enum, one file per case with the case's status. `tracking_required` is
     * answered from K3-S5 on, for an explicit `location_enabled: false` alone. `notifications_required` is answered only when the app says `notifications_enabled:
     * false` in offer mode (a missing value is "unknown" and never refuses): the sample of the refusal says false, the
     * sample of the answer says true.
     */
    public function test_every_reason_a_shift_does_not_start_has_its_file(): void
    {
        foreach (\App\Domain\Courier\Enums\ShiftStartRefusal::cases() as $refusal) {
            $fixture = CourierContract::fixture("courier.shift_start.{$refusal->status()}.{$refusal->value}");
            $this->assertSame($refusal->status(), $fixture['status']);
            $this->assertSame($refusal->value, $fixture['response']['data']['reason']);
        }
        $this->assertSame(
            // Review M7: no `blocked` (a blocked account is refused by the guard: 401 on every route)
            ['shift_on_other_device', 'notifications_required', 'tracking_required', 'app_outdated'],
            array_column(\App\Domain\Courier\Enums\ShiftStartRefusal::cases(), 'value'),
        );
        $files = array_filter(CourierContract::names(), fn (string $name) => preg_match('/^courier\.shift_start\.\d{3}\./', $name) === 1);
        $this->assertCount(count(\App\Domain\Courier\Enums\ShiftStartRefusal::cases()), $files);

        $this->assertTrue(CourierContract::fixture('courier.shift_start')['request']['body']['notifications_enabled']);
        $this->assertFalse(CourierContract::fixture('courier.shift_start.422.notifications_required')['request']['body']['notifications_enabled']);
        $this->assertArrayHasKey('notifications_enabled', (new \App\Domain\Courier\Http\Requests\CourierShiftStartRequest())->rules());
        $this->assertFalse(CourierContract::fixture('courier.shift_start.422.tracking_required')['request']['body']['location_enabled']);
        $this->assertTrue(CourierContract::fixture('courier.shift_start.tracking')['request']['body']['location_enabled']);
    }

    /**
     * An op_id sent again answers what was stored for it, `data` included (courier_ops.result_data): an applied op
     * reads `duplicate`, a rejected one the same reason and the same data (not computed again). The answer carries the
     * server's clock at the top: the app works its own skew out of it, there is no clock_skew status.
     */
    public function test_a_repeated_op_answers_the_stored_result_and_every_sync_answer_the_servers_time(): void
    {
        $repeated = CourierContract::response('courier.sync.result.repeated')['data']['results'];
        $this->assertSame([CourierSyncStatus::DUPLICATE->value, CourierSyncStatus::REJECTED->value], array_column($repeated, 'status'));
        $first = CourierContract::response('courier.sync.result.rejected.wait_required')['data']['results'][0];
        $this->assertSame($first['reason'], $repeated[1]['reason']);
        $this->assertSame($first['data'], $repeated[1]['data']);
        $this->assertSame($first['op_id'], $repeated[1]['op_id']);

        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            if (str_starts_with($name, 'courier.sync') && $fixture['status'] === 200) {
                $this->assertSame(['results', 'rev', 'server_time'], array_keys($fixture['response']['data']), $name);
                $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d/', $fixture['response']['data']['server_time'], $name);
            }
        }
        $this->assertNotContains('clock_skew', CourierSyncStatus::values());
        $this->assertNotContains('clock_skew', array_column(CourierSyncRejectReason::cases(), 'value'));
    }

    public function test_every_sync_status_and_reject_reason_has_its_file(): void
    {
        foreach (CourierSyncRejectReason::cases() as $reason) {
            $fixture = CourierContract::fixture("courier.sync.result.rejected.{$reason->value}");
            $result = $fixture['response']['data']['results'][0];
            $this->assertSame(CourierSyncStatus::REJECTED->value, $result['status']);
            $this->assertSame($reason->value, $result['reason']);
            // The op that was rejected is one the reason applies to (the table of 7.2)
            $this->assertContains(CourierOpType::from($fixture['request']['body']['ops'][0]['type']), $reason->ops(), $reason->value);
        }
        $files = array_filter(CourierContract::names(), fn (string $name) => str_starts_with($name, 'courier.sync.result.rejected.'));
        $this->assertCount(count(CourierSyncRejectReason::cases()), $files, 'A reject fixture without its enum case');

        // What a rejection carries: only these three, and only these keys
        $this->assertSame(['due' => '75000.00'], CourierContract::response('courier.sync.result.rejected.cash_limit')['data']['results'][0]['data']);
        $this->assertSame(['attempts_left' => 4], CourierContract::response('courier.sync.result.rejected.code_invalid')['data']['results'][0]['data']);
        $this->assertSame(['wait_s' => 240], CourierContract::response('courier.sync.result.rejected.wait_required')['data']['results'][0]['data']);
        // No longer the courier's: nothing of the delivery comes back
        $this->assertNull(CourierContract::response('courier.sync.result.rejected.not_assigned')['data']['results'][0]['delivery']);

        $statuses = [];
        foreach (CourierContract::names() as $name) {
            if (!str_starts_with($name, 'courier.sync') || CourierContract::fixture($name)['status'] !== 200) {
                continue;
            }
            $fixture = CourierContract::fixture($name);
            $results = $fixture['response']['data']['results'];
            // One result per op, in the order sent
            $this->assertSame(array_column($fixture['request']['body']['ops'], 'op_id'), array_column($results, 'op_id'), $name);
            foreach ($results as $result) {
                $this->assertSame(['op_id', 'status', 'reason', 'data', 'delivery'], array_keys($result), $name);
                $status = CourierSyncStatus::from($result['status']);
                $statuses[$status->value] = true;
                $this->assertSame($status === CourierSyncStatus::REJECTED, $result['reason'] !== null, $name);
                if ($status === CourierSyncStatus::RETRY) {
                    $this->assertNull($result['delivery'], $name);
                }
                if (in_array($status, [CourierSyncStatus::APPLIED, CourierSyncStatus::DUPLICATE], true)) {
                    $this->assertNotNull($result['delivery'], $name);
                }
            }
            foreach ($fixture['request']['body']['ops'] as $op) {
                $this->assertSame(['op_id', 'seq', 'type', 'delivery_uuid', 'occurred_at', 'offline', 'payload'], array_keys($op), $name);
                CourierOpType::from($op['type']);
            }
        }
        $this->assertSame(CourierSyncStatus::values(), array_values(array_intersect(CourierSyncStatus::values(), array_keys($statuses))), 'A sync status without a fixture');
    }

    public function test_every_delivery_has_the_one_shape_and_staff_see_two_fields_more(): void
    {
        // The accepted one has every nested object filled but `fail` and `handover`
        $canonical = CourierContract::response('courier.delivery.accepted')['data'];
        $staff = CourierContract::response('dispatch.deliveries')['data']['deliveries'][0];
        $this->assertSame(array_merge(array_keys($canonical), ['courier', 'last_contact_s']), array_keys($staff));
        $this->assertSame(
            ['uuid', 'order_uuid', 'order_code', 'state', 'version', 'sequence', 'offer_expires_at', 'pickup', 'dropoff', 'customer', 'items', 'payment', 'confirmation',
                'code_attempts_left', 'earning', 'flags', 'fail', 'handover', 'times', 'food_lost_at', 'food_lost_charged'],
            array_keys($canonical),
        );
        $this->assertSame(['assigned_at', 'accepted_at', 'picked_up_at', 'arrived_at', 'completed_at', 'returned_at', 'ended_at'], array_keys($canonical['times']));
        $this->assertNotNull($canonical['customer']);
        $this->assertNotNull($canonical['dropoff']);
        // The failed one fills `fail`
        $failed = CourierContract::response('courier.delivery.failed')['data'];
        $this->assertSame(['reason', 'note', 'failed_at', 'can_return_at'], array_keys($failed['fail']));
        $this->assertNull($canonical['fail']);

        $seen = 0;
        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            foreach ($this->deliveriesIn($fixture['response'] ?? null) as $delivery) {
                $seen++;
                $isStaff = array_key_exists('last_contact_s', $delivery);
                $this->assertSame(str_starts_with($name, 'dispatch.'), $isStaff, "{$name}: the staff's delivery is on the staff's routes only");
                $this->assertNull(CourierContract::difference($isStaff ? $staff : $canonical, $delivery), "{$name}: " . CourierContract::difference($isStaff ? $staff : $canonical, $delivery));
                $this->assertNull(CourierContract::difference($failed['fail'], $delivery['fail']), $name);

                $state = DeliveryState::from($delivery['state']);
                ConfirmationMode::from($delivery['confirmation']);
                $this->assertSame($state === DeliveryState::OFFERED, $delivery['offer_expires_at'] !== null, "{$name}: only an offer expires");
                $this->assertSame($delivery['fail'] !== null, $state === DeliveryState::FAILED || ($delivery['fail'] !== null && $state === DeliveryState::CANCELED), "{$name}: fail is filled while failed (and kept when cancelled after it)");
                if ($delivery['fail'] !== null) {
                    FailReason::from($delivery['fail']['reason']);
                }
                // Staff always read the customer and the address
                if ($isStaff) {
                    $this->assertNotNull($delivery['customer'], $name);
                    $this->assertNotNull($delivery['dropoff'], $name);
                } else {
                    // Review m15: an offer shows the branch, the address and the money, never who the customer is
                    if ($state === DeliveryState::OFFERED) {
                        $this->assertNull($delivery['customer'], "{$name}: an offer names no customer");
                        $this->assertNotNull($delivery['dropoff'], "{$name}: an offer shows the address");
                    }
                    // Review B1: once cancelled the courier reads neither (only "bring the food back")
                    if ($state === DeliveryState::CANCELED) {
                        $this->assertNull($delivery['customer'], "{$name}: cancelled");
                        $this->assertNull($delivery['dropoff'], "{$name}: cancelled");
                    }
                    if ($delivery['dropoff'] === null) {
                        $this->assertNull($delivery['customer'], $name);
                    }
                }
                // Review B2: ended_at exactly on the two final states
                $this->assertSame($state->isFinal(), $delivery['times']['ended_at'] !== null, "{$name}: times.ended_at");
                // Review m18: whom to meet for a hand-over on the way
                if ($delivery['handover'] !== null) {
                    $this->assertSame(['role', 'name', 'phone'], array_keys($delivery['handover']), $name);
                    $this->assertContains($delivery['handover']['role'], \App\Domain\Courier\Enums\HandoverRole::values(), $name);
                    $this->assertTrue($delivery['flags']['handover_pending'], $name);
                    if ($delivery['handover']['role'] === 'to' && !$isStaff) {
                        $this->assertNull($delivery['customer'], "{$name}: the former courier reads no customer");
                        $this->assertNull($delivery['dropoff'], $name);
                    }
                }
            }
        }
        $this->assertGreaterThan(25, $seen);
        $this->assertSame('from', CourierContract::response('courier.delivery.handover_pending')['data']['handover']['role']);
        $this->assertSame('to', CourierContract::response('courier.delivery.handover_from')['data']['handover']['role']);
        // B1: the active list holds a cancelled delivery whose food is still out
        $states = array_column(CourierContract::response('courier.deliveries.active')['data']['deliveries'], 'state');
        $this->assertContains('canceled', $states);
        $this->assertTrue(CourierContract::response('courier.delivery.canceled_return')['data']['flags']['return_pending']);

        $history = CourierContract::response('courier.deliveries.history')['data'];
        $this->assertNull($history['deliveries'][0]['customer']);
        $this->assertNull($history['deliveries'][0]['dropoff']);
        $this->assertNull($history['rev']);
        $this->assertIsString($history['next_cursor']);
        $active = CourierContract::response('courier.deliveries.active')['data'];
        $this->assertSame(['deliveries', 'rev', 'next_cursor'], array_keys($active));
        $this->assertIsString($active['rev']);
        $this->assertNull($active['next_cursor']);
        // accept: state and version only (the stored Idempotency-Key answer holds nothing personal)
        $this->assertSame(['state', 'version'], array_keys(CourierContract::response('courier.accept')['data']));
    }

    /**
     * Review M4, M6: a dispatch write on a delivery answers `{uuid, state, version}` (its Idempotency-Key answer is
     * stored for a day outside row-level security: no customer in it; the page reads the delivery again), may send
     * the `version` it saw, and a version never goes back.
     */
    public function test_a_dispatch_write_answers_uuid_state_and_version_and_may_send_the_version_it_saw(): void
    {
        $writes = [
            'dispatch.reassign' => \App\Domain\Courier\Http\Requests\DispatchReassignRequest::class,
            'dispatch.pickup' => \App\Domain\Courier\Http\Requests\DispatchPickupRequest::class,
            'dispatch.release' => \App\Domain\Courier\Http\Requests\DispatchReleaseRequest::class,
            'dispatch.resolve_failure' => \App\Domain\Courier\Http\Requests\DispatchResolveFailureRequest::class,
            'dispatch.resolve_failure.cancel' => \App\Domain\Courier\Http\Requests\DispatchResolveFailureRequest::class,
            'dispatch.override_confirm' => \App\Domain\Courier\Http\Requests\DispatchOverrideConfirmRequest::class,
            'dispatch.returned' => \App\Domain\Courier\Http\Requests\DispatchReturnedRequest::class,
        ];
        foreach ($writes as $name => $request) {
            $fixture = CourierContract::fixture($name);
            $this->assertSame(['uuid', 'state', 'version'], array_keys($fixture['response']['data']), $name);
            DeliveryState::from($fixture['response']['data']['state']);
            $this->assertArrayHasKey('version', (new $request())->rules(), "{$name}: the body may carry the version the page saw");
            $this->assertIsInt($fixture['request']['body']['version'], $name);
            $this->assertGreaterThan($fixture['request']['body']['version'], $fixture['response']['data']['version'], "{$name}: a version never goes back");
        }
        foreach (CourierContract::names() as $name) {
            if (str_starts_with($name, 'dispatch.') && !in_array($name, ['dispatch.deliveries'], true)) {
                $this->assertSame([], $this->deliveriesIn(CourierContract::fixture($name)['response'] ?? null), "{$name}: only the list reads whole deliveries");
            }
        }
        // m22: the food is back at the store: "send the courier again" is refused, the order waits for cancel
        $this->assertSame('already_returned', CourierContract::response('dispatch.resolve_failure.409.already_returned')['data']['reason']);
    }

    /**
     * Review m16, m17: the times of a sync sample obey the rules they illustrate (nothing happens after the batch
     * left, `returned` waits fail_return_after_s after `failed`, `too_old` is older than 72 hours), and a delivered
     * op sent offline in code mode without a code is applied and marked for the staff.
     */
    public function test_the_sync_samples_obey_the_clock_rules_they_show(): void
    {
        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            if (!str_starts_with($name, 'courier.sync') || $fixture['status'] !== 200) {
                continue;
            }
            $sent = Carbon::parse($fixture['request']['body']['sent_at']);
            $this->assertTrue($sent->lte(Carbon::parse($fixture['response']['data']['server_time'])), $name);
            foreach ($fixture['request']['body']['ops'] as $op) {
                $this->assertTrue(Carbon::parse($op['occurred_at'])->lte($sent), "{$name}: an op of the future");
                $this->assertTrue(Str::isUuid($op['op_id'], 7), "{$name}: op_id is a UUIDv7");
            }
        }
        $returned = CourierContract::fixture('courier.sync.failed_returned');
        $failedAt = Carbon::parse($returned['response']['data']['results'][0]['delivery']['fail']['failed_at']);
        $this->assertTrue(Carbon::parse($returned['request']['body']['ops'][1]['occurred_at'])->gte($failedAt->addSeconds((int) config('courier.settings.fail_return_after_s'))));
        $old = CourierContract::fixture('courier.sync.result.rejected.too_old')['request']['body'];
        $this->assertGreaterThan((int) config('courier.sync.max_age_hours'), Carbon::parse($old['ops'][0]['occurred_at'])->diffInHours(Carbon::parse($old['sent_at'])));

        $noCode = CourierContract::fixture('courier.sync.offline_no_code');
        $this->assertTrue($noCode['request']['body']['ops'][0]['offline']);
        $this->assertNull($noCode['request']['body']['ops'][0]['payload']['code']);
        $result = $noCode['response']['data']['results'][0];
        $this->assertSame(['applied', 'delivered', true], [$result['status'], $result['delivery']['state'], $result['delivery']['flags']['disputed']]);
        $online = CourierContract::fixture('courier.sync.result.rejected.confirmation_required');
        $this->assertFalse($online['request']['body']['ops'][0]['offline']);
    }

    public function test_coded_values_are_the_enums_and_money_and_time_have_one_format(): void
    {
        $sets = [
            'end_reason' => CourierShiftEndReason::values(), 'offer_mode' => OfferMode::values(), 'end_shift_with_cash' => EndShiftWithCash::values(),
            'pay_mode' => CourierPayMode::values(), 'cancel_reason' => array_map(fn (CancelReason $reason) => $reason->value, CancelReason::deliveryFailures()),
        ];
        $money = ['cash_to_collect', 'total', 'delivery_fee', 'due_at_pickup', 'earning', 'balance', 'held', 'limit', 'due', 'pay_amount', 'cash_limit',
            // K2
            'max_payout', 'max_receivable', 'amount', 'balance_after', 'cash_collected', 'cash_balance', 'received', 'paid_out', 'prepaid_undelivered', 'max', 'expected_cash'];
        // Below zero: the store owes the courier
        $signed = ['balance', 'amount', 'balance_after', 'cash_balance'];
        $times = ['offer_expires_at', 'assigned_at', 'accepted_at', 'picked_up_at', 'arrived_at', 'completed_at', 'returned_at', 'failed_at', 'can_return_at', 'started_at', 'ended_at', 'server_time', 'created_at', 'resolved_at', 'expires_at', 'occurred_at', 'sent_at', 'last_received_at'];

        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            foreach ($sets as $key => $values) {
                foreach (CourierContract::pluck($fixture, $key) as $value) {
                    $this->assertTrue($value === null || in_array($value, $values, true), "{$name}: {$key} = " . json_encode($value));
                }
            }
            foreach ($money as $key) {
                foreach (CourierContract::pluck($fixture['response'] ?? $fixture['data'], $key) as $value) {
                    $this->assertTrue($value === null || (is_string($value) && preg_match(in_array($key, $signed, true) ? '/^-?\d+\.\d{2}$/' : '/^\d+\.\d{2}$/', $value) === 1), "{$name}: {$key} = " . json_encode($value) . ' is not a decimal string');
                }
            }
            foreach ($times as $key) {
                foreach (CourierContract::pluck($fixture, $key) as $value) {
                    $this->assertTrue($value === null || (is_string($value) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{6}Z$/', $value) === 1), "{$name}: {$key} = " . json_encode($value));
                }
            }
            // Never the confirmation code in an answer, an event or a push (a request may carry it)
            $this->assertSame([], CourierContract::pluck($fixture['response'] ?? $fixture['data'], 'code'), "{$name}: an answer carries a code");
            $this->assertSame([], CourierContract::pluck($fixture['response'] ?? $fixture['data'], 'delivery_code'), $name);
        }
    }

    public function test_me_carries_the_store_settings_the_app_needs_and_the_later_waves_null(): void
    {
        $me = CourierContract::response('courier.me')['data'];
        $this->assertSame(['courier', 'shift', 'ingest', 'settings', 'gps', 'cash', 'release', 'server_time', 'rev'], array_keys($me));
        $this->assertSame(['id', 'name', 'phone', 'store', 'branch', 'permissions'], array_keys($me['courier']));
        $this->assertNull($me['ingest'], 'K3');
        $this->assertNull($me['gps'], 'K3');
        $this->assertNull($me['cash'], 'K2');
        $this->assertSame(['uuid', 'state', 'started_at', 'ended_at', 'end_reason', 'needs_reassign', 'this_device'], array_keys($me['shift']));
        $this->assertTrue($me['shift']['this_device']);
        $this->assertFalse(CourierContract::response('courier.me.other_device')['data']['shift']['this_device']);
        CourierShiftState::from($me['shift']['state']);
        AppReleaseState::from($me['release']['state']);
        $this->assertSame(['state', 'latest', 'url'], array_keys($me['release']));
        foreach ($me['courier']['permissions'] as $permission) {
            Permission::from($permission);
        }

        // The defaults of a store that changed nothing (config/courier.php), the reason lists as codes
        $defaults = config('courier.settings');
        foreach ($me['settings'] as $key => $value) {
            if ($key === 'decline_reasons') {
                $this->assertSame(array_column(DeclineReason::choices(), 'value'), $value, 'never no_answer: that one is the system\'s');
            } elseif ($key === 'fail_reasons') {
                $this->assertSame(FailReason::values(), $value);
            } else {
                $this->assertSame($defaults[$key], $value, "settings.{$key}");
            }
        }
        // Not the app's business: what only the staff's pages and the server use
        $this->assertSame(['pickup_requires_ready', 'track_idle', 'pay_amount', 'cash_limit'], array_values(array_diff(CourierSettings::FIELDS, array_keys($me['settings']))));

        $this->assertNull(CourierContract::response('courier.me.no_shift')['data']['shift']);
        $this->assertNull(CourierContract::response('courier.me.no_shift')['data']['courier']['branch']);
        CourierContract::assertMatches('courier.me', CourierContract::response('courier.me.no_shift'));
        // The filled form of the K2 and K3 objects, frozen now so that the K1 models already parse it
        $later = CourierContract::response('courier.me.tracking')['data'];
        $this->assertSame(['token', 'expires_at', 'url'], array_keys($later['ingest']));
        $this->assertSame(['active', 'idle', 'paused', 'max_batch', 'max_age_s'], array_keys($later['gps']));
        $this->assertSame(array_keys($later['gps']['active']), array_keys($later['gps']['idle']));
        $this->assertSame(['sample_s', 'heartbeat_s'], array_keys($later['gps']['paused']));
        $this->assertSame(['balance', 'held', 'limit'], array_keys($later['cash']));
        CourierContract::assertMatches('courier.me.tracking', CourierContract::response('courier.me'));
        $start = CourierContract::response('courier.shift_start')['data'];
        $this->assertSame(['shift', 'ingest', 'gps'], array_keys($start));
    }

    public function test_the_staff_fixtures_are_the_settings_the_issues_and_the_live_list_of_the_plan(): void
    {
        $settings = CourierContract::response('dispatch.settings')['data'];
        $this->assertSame(config('courier.settings'), $settings, 'GET /dispatch/settings of a store that saved nothing is the config');
        $this->assertSame(CourierSettings::FIELDS, array_keys($settings));
        CourierContract::assertMatches('dispatch.settings', CourierContract::response('dispatch.settings_update'));
        // K3: a key of its own, only where the couriers are tracked
        $this->assertSame($settings + ['courier_gps' => true], CourierContract::response('dispatch.settings.tracking')['data']);
        $this->assertSame([], array_values(array_diff(array_keys(CourierContract::fixture('dispatch.settings_update')['request']['body']), CourierSettings::FIELDS)));

        // K2: the reasons about cash, in a list of their own
        $cash = CourierContract::response('dispatch.issues.cash')['data']['issues'];
        $this->assertSame([CourierIssueReason::OVER_LIMIT->value, CourierIssueReason::CASH_UNSETTLED->value, CourierIssueReason::LOST_THEN_DELIVERED->value], array_column($cash, 'reason'));
        foreach (array_merge(CourierContract::response('dispatch.issues')['data']['issues'], $cash) as $issue) {
            $this->assertSame(['uuid', 'type', 'reason', 'created_at', 'courier', 'delivery_uuid', 'order_uuid', 'order_code', 'decisions', 'resolved_at', 'decision', 'resolved_by', 'note'], array_keys($issue));
            CourierOpType::from($issue['type']);
            $reason = CourierIssueReason::from($issue['reason']);
            $this->assertSame(array_map(fn (CourierIssueDecision $decision) => $decision->value, $reason->decisions()), $issue['decisions']);
            $this->assertSame($issue['resolved_at'] === null, $issue['decision'] === null);
            $this->assertTrue($issue['decision'] === null || in_array($issue['decision'], $issue['decisions'], true));
        }
        CourierContract::assertMatches('dispatch.issue_resolve', ['data' => CourierContract::response('dispatch.issues')['data']['issues'][1]] + CourierContract::response('dispatch.issue_resolve'));
        // Every decision of the plan belongs to some reason
        $decisions = [];
        foreach (CourierIssueReason::cases() as $reason) {
            array_push($decisions, ...$reason->decisions());
        }
        $this->assertSame([], array_udiff(CourierIssueDecision::cases(), $decisions, fn ($a, $b) => strcmp($a->value, $b->value)));

        foreach (CourierContract::response('dispatch.couriers_live')['data'] as $row) {
            $this->assertSame(['courier', 'on_shift', 'online', 'needs_reassign', 'active_deliveries', 'last_seen_s', 'position'], array_keys($row));
            $this->assertSame(['id', 'name'], array_keys($row['courier']));
        }
        // K2: the same rows with the balance, for a holder of courier_cash.manage
        foreach (CourierContract::response('dispatch.couriers_live.cash')['data'] as $index => $row) {
            $this->assertIsString($row['cash_balance']);
            unset($row['cash_balance']);
            $this->assertSame(CourierContract::response('dispatch.couriers_live')['data'][$index], $row);
        }
        $this->assertSame([], CourierContract::response('courier.decline')['data']);
    }

    /**
     * K2-S0 (docs/PHASE7_K2_PLAN.md 2.2): the accounts and their lines are one shape on every screen, and the samples add up.
     */
    public function test_the_cash_fixtures_have_one_shape_and_add_up(): void
    {
        $lines = 0;
        foreach (['courier.cash', 'dispatch.cash_entries'] as $name) {
            $entries = CourierContract::response($name)['data']['entries'];
            foreach ($entries as $index => $entry) {
                $this->assertSame(['uuid', 'type', 'amount', 'balance_after', 'order_code', 'order_uuid', 'note', 'created_at'], array_keys($entry), $name);
                $this->assertSame($entry['order_code'] === null, $entry['order_uuid'] === null, "{$name}: {$index}: the number and the uuid are one order's");
                CashEntryType::from($entry['type']);
                // Newest first: each balance is the one below it and its own amount
                $below = $entries[$index + 1]['balance_after'] ?? '0.00';
                $this->assertSame($entry['balance_after'], bcadd($below, $entry['amount'], 2), "{$name}: {$index}");
                $lines++;
            }
        }
        $this->assertSame(10, $lines);
        $cash = CourierContract::response('courier.cash')['data'];
        $this->assertSame(['balance', 'held', 'limit', 'max_payout', 'entries', 'next_cursor'], array_keys($cash));
        $this->assertSame($cash['entries'][0]['balance_after'], $cash['balance']);

        $earnings = CourierContract::response('courier.earnings')['data'];
        $this->assertSame(['total', 'deliveries', 'cash_collected', 'days'], array_keys($earnings));
        $this->assertSame($earnings['total'], array_reduce($earnings['days'], fn (string $sum, array $day) => bcadd($sum, $day['amount'], 2), '0.00'));
        $this->assertSame($earnings['deliveries'], array_sum(array_column($earnings['days'], 'deliveries')));

        // The till reads what the panel reads, without the time of the last hand-over
        $accounts = CourierContract::response('dispatch.cash')['data'];
        $this->assertSame(['courier', 'balance', 'held', 'limit', 'limit_own', 'max_receivable', 'max_payout', 'due_orders', 'last_received_at'], array_keys($accounts[0]));
        $this->assertSame(array_map(fn (array $row) => array_diff_key($row, ['last_received_at' => true]), $accounts), CourierContract::response('pos.courier_cash')['data']);
        foreach ($accounts as $account) {
            $this->assertSame(['id', 'name', 'active'], array_keys($account['courier']));
            foreach ($account['due_orders'] as $order) {
                $this->assertSame(['order_code', 'delivery_uuid', 'due'], array_keys($order));
            }
        }

        // A sample taken above the limit is a person's decision (K2), and lost food needs a note
        $this->assertTrue(CourierContract::fixture('dispatch.pickup.override_limit')['request']['body']['override_limit']);
        $this->assertSame('lost', CourierContract::fixture('dispatch.returned.lost')['request']['body']['result']);
        $this->assertNotNull(CourierContract::fixture('dispatch.returned.lost')['request']['body']['note']);
        $this->assertNotSame('0.00', CourierContract::response('courier.delivery.cash_due')['data']['payment']['due_at_pickup']);
    }

    /**
     * The story of order K7M2QX (`pay_mode` delivery_fee, limit 0) by the formulas of docs/PHASE7_PLAN.md 5.4, over every sample that
     * tells a part of it: S = the cash without the fee; paid in S, collected the cash, kept the fee: the account is at zero.
     */
    public function test_the_cash_fixtures_tell_one_story(): void
    {
        $payment = CourierContract::response('courier.delivery.cash_due')['data']['payment'];
        $order = CourierContract::response('courier.delivery.cash_due')['data']['order_code'];
        $goods = bcsub($payment['cash_to_collect'], $payment['delivery_fee'], 2);

        // Every order of the samples has one fee, and what a delivered one earned is that fee
        $fees = [];
        foreach (CourierContract::names() as $name) {
            foreach ($this->deliveriesIn(CourierContract::fixture($name)['response'] ?? null) as $delivery) {
                $this->assertSame($fees[$delivery['order_code']] ??= $delivery['payment']['delivery_fee'], $delivery['payment']['delivery_fee'], $name);
                $this->assertContains($delivery['earning'], [null, $delivery['payment']['delivery_fee']], $name);
            }
        }

        $journal = CourierContract::response('courier.cash')['data'];
        $entries = array_reverse($journal['entries']);
        $same = fn (array $entry) => array_intersect_key($entry, array_flip(['uuid', 'type', 'amount', 'balance_after', 'order_code', 'order_uuid', 'created_at']));
        $this->assertSame(array_map($same, $journal['entries']), array_map($same, CourierContract::response('dispatch.cash_entries')['data']['entries']), 'the courier and the store read one journal');
        $this->assertSame($journal['balance'], array_reduce($entries, fn (string $sum, array $entry) => bcadd($sum, $entry['amount'], 2), '0.00'));
        $this->assertSame(array_column($entries, 'created_at'), collect($entries)->pluck('created_at')->sort()->values()->all(), 'in the order they were written');
        foreach ($entries as $entry) {
            $sign = CashEntryType::from($entry['type'])->sign();
            $this->assertTrue($sign === null || bccomp($entry['amount'], '0', 2) === $sign, $entry['type']);
            if ($entry['type'] === 'fee_kept' && isset($fees[$entry['order_code']])) {
                $this->assertSame('-' . $fees[$entry['order_code']], $entry['amount'], $entry['order_code']);
            }
        }
        $of = fn (string $type) => array_values(array_filter($entries, fn (array $entry) => $entry['type'] === $type));
        $about = array_values(array_filter($entries, fn (array $entry) => $entry['order_code'] === $order));
        $this->assertSame([['collected', $payment['cash_to_collect']], ['fee_kept', '-' . $payment['delivery_fee']]], array_map(fn (array $entry) => [$entry['type'], $entry['amount']], $about));
        $this->assertSame(['-' . $goods], array_column($of('handover'), 'amount'), 'what was due before the pickup, and no more');
        // The line names its order as the corrections want it
        $this->assertSame(CourierContract::fixture('dispatch.cash_non_cash')['request']['body']['order_uuid'], $about[0]['order_uuid']);
        $this->assertSame(CourierContract::response('courier.delivery.cash_due')['data']['order_uuid'], $about[0]['order_uuid']);
        $this->assertSame('0.00', $about[1]['balance_after'], 'who paid in owes nothing after the delivery');

        // B = 0, H = 0, L = 0: the same due on every screen that asks for it, and the most that can be received
        $due = CourierContract::response('dispatch.cash')['data'][0];
        $this->assertSame(['0.00', '0.00', '0.00', $order], [$due['balance'], $due['held'], $due['limit'], $due['due_orders'][0]['order_code']]);
        $rejected = CourierContract::response('courier.sync.result.rejected.cash_limit')['data']['results'][0];
        foreach ([
            'due_at_pickup' => $payment['due_at_pickup'], 'due_orders' => $due['due_orders'][0]['due'], 'max_receivable' => $due['max_receivable'],
            'pickup' => CourierContract::response('dispatch.pickup.409.cash_limit')['data']['due'], 'order route' => CourierContract::response('order.status.409.cash_limit')['data']['due'],
            'sync' => $rejected['data']['due'], 'sync delivery' => $rejected['delivery']['payment']['due_at_pickup'],
            'most' => CourierContract::response('dispatch.cash_receive.422.exceeds_due')['data']['max'], 'most at the till' => CourierContract::response('pos.courier_cash_receive.422.exceeds_due')['data']['max'],
        ] as $where => $sum) {
            $this->assertSame($goods, $sum, $where);
        }
        foreach (['dispatch.cash_receive', 'pos.courier_cash_receive'] as $name) {
            $this->assertSame([$goods, "-{$goods}"], [CourierContract::fixture($name)['request']['body']['counted_amount'], CourierContract::response($name)['data']['balance']], $name);
        }
        $push = CourierContract::fixture('push.cash_received')['data'];
        $this->assertSame([$goods, "-{$goods}"], [$push['amount'], $push['balance']]);
        $shift = CourierContract::response('pos.shift_courier_cash')['data'];
        $this->assertSame([$goods, $of('payout')[0]['amount'], $goods], [$shift['received'], $shift['paid_out'], $shift['prepaid_undelivered']]);

        // Corrections of the account at zero: its cash was none after all, and food charged by hand
        $this->assertSame('-' . $payment['cash_to_collect'], CourierContract::response('dispatch.cash_non_cash')['data']['balance']);
        $charge = CourierContract::fixture('dispatch.cash_charge');
        $this->assertSame($charge['request']['body']['amount'], $charge['response']['data']['balance']);
        $this->assertSame($charge['request']['path'], CourierContract::fixture('dispatch.cash_charge.409.already_charged')['request']['path']);

        // The day of the journal in the earnings: the two fees kept that day
        $days = array_column(CourierContract::response('courier.earnings')['data']['days'], 'amount', 'date');
        $this->assertSame(bcmul(array_reduce($of('fee_kept'), fn (string $sum, array $entry) => bcadd($sum, $entry['amount'], 2), '0'), '-1', 2), $days['2027-01-15']);
    }

    /**
     * Every Delivery object in $value: an object that has both `order_uuid` and `pickup`.
     *
     * @return list<array<string, mixed>>
     */
    private function deliveriesIn(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $found = isset($value['order_uuid'], $value['pickup']) ? [$value] : [];
        foreach ($value as $child) {
            array_push($found, ...$this->deliveriesIn($child));
        }

        return $found;
    }
}
