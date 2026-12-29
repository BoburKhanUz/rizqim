<?php

namespace Tests\Feature\Courier\Till;

use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Events\CourierCashChanged;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Pos\Reports\AccountingExport;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Events\Broadcast\ShiftChangedBroadcast;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\PosApproval;
use App\Models\User;
use App\Rules\WholeSom;
use App\Services\Auth\PermissionService;
use App\Services\Telegram\TelegramMessenger;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Feature\PosBooking\FakeTelegramMessenger;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S3T (docs/PHASE7_K2_PLAN.md 2.2, 3: I-2, I-6): a courier's cash through the drawer of a till's shift.
 */
class CourierCashAtTheTillTest extends TestCase
{
    use RefreshDatabase;
    use TillFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpTill();
    }

    /** The store owes this courier. */
    private function owed(User $courier, string $amount): void
    {
        $this->accepted($courier->is($this->courier) ? $this->phone : $this->theirs, ['total_price' => $amount]);
        $this->receive($courier, $amount)->assertOk();
    }

    private function owes(User $courier, string $amount): void
    {
        app(CashOffice::class)->charge($this->store->id, $courier->id, Money::of($amount), 'Qarz', null, $this->owner);
    }

    private function withoutCashInOut(): void
    {
        app(PermissionService::class)->setOverride($this->store, UserRole::CASHIER, Permission::POS_CASH_IN_OUT, false);
    }

    public function test_the_till_lists_the_same_accounts_as_the_panel(): void
    {
        $this->accepted();
        $this->owed($this->second, '15000');
        $answer = $this->pos('GET', '/courier-cash')->assertOk();
        CourierContract::assertMatches('pos.courier_cash', $answer->json());
        $this->assertSame('', $answer->json('message'));
        $panel = $this->dispatch($this->manager, 'GET', 'cash')->assertOk()->json('data');
        $this->assertSame(array_map(fn (array $row) => Arr::except($row, 'last_received_at'), $panel), $answer->json('data'));
        $this->assertSame(['50000.00', '50000.00'], [collect($answer->json('data'))->firstWhere('courier.id', $this->courier->id)['max_receivable'], collect($answer->json('data'))->firstWhere('courier.id', $this->courier->id)['due_orders'][0]['due']]);
    }

    public function test_cash_received_is_one_movement_of_the_open_shift(): void
    {
        $this->accepted();
        $before = $this->expected();
        $answer = $this->tillReceive($this->courier, '30000', ['note' => 'Birinchi qism'])->assertOk();
        CourierContract::assertMatches('pos.courier_cash_receive', $answer->json());
        $this->assertSame(['OK', '-30000.00', '0.00'], [$answer->json('message'), $answer->json('data.balance'), $answer->json('data.held')]);
        $handover = CourierCashHandover::query()->sole();
        $movement = CashMovement::query()->where('category', 'courier')->sole();
        $this->assertSame([$handover->uuid, $movement->uuid], [$answer->json('data.handover_uuid'), $answer->json('data.cash_movement_uuid')]);
        $this->assertSame(['in', 'till', '30000.00', $this->cashier->id, (int) $this->shift->id, (int) $this->shift->branch_id, 'Birinchi qism'],
            [$handover->direction->value, $handover->source->value, (string) $handover->counted_amount, $handover->received_by, $handover->shift_id, $handover->branch_id, $handover->note]);
        // The courier's name stands in the shift's report; the staff's words about them do not
        $this->assertSame(['cash_in', '30000.00', $this->courier->id, $this->cashier->id, $this->till['device']->id, null, null],
            [$movement->type->value, (string) $movement->amount, $movement->employee_id, $movement->user_id, $movement->device_id, $movement->note, $movement->approved_by]);
        $this->assertSame(self::plus($before, '30000'), $this->expected());
        $audit = AuditLog::query()->where('action', 'pos.cash_movement')->sole();
        $this->assertStringNotContainsString('Birinchi qism', json_encode([$audit->meta, $audit->after]) ?: '');
        $this->assertSame(1, AuditLog::query()->where('action', 'courier_cash.receive')->count());
        $this->paired();
    }

    public function test_cash_given_back_leaves_the_drawer_and_never_more_than_it_holds(): void
    {
        $this->owed($this->courier, '150000');
        CourierContract::assertMatches('pos.courier_cash_payout.422.exceeds_credit', $this->tillPayout($this->courier, '150001')->assertStatus(422)->assertJsonPath('data.max', '150000.00')->json());
        $empty = $this->tillPayout($this->courier, '100001')->assertStatus(409)->assertJsonPath('data.expected_cash', '100000.00');
        $this->assertSame(CourierContract::response('pos.courier_cash_payout.409.not_enough_cash')['message'], $empty->json('message'));
        CourierContract::assertMatches('pos.courier_cash_payout.409.not_enough_cash', $empty->json());
        $this->assertSame([0, '-150000.00'], [$this->movements(), $this->balance()]);
        $answer = $this->tillPayout($this->courier, '100000')->assertOk();
        CourierContract::assertMatches('pos.courier_cash_payout', $answer->json());
        $this->assertSame(['-50000.00', '0.00'], [$answer->json('data.balance'), $this->expected()]);
        $this->paired();
    }

    public function test_refusals_are_the_fixtures_and_write_nothing(): void
    {
        $this->accepted();
        $deliverer = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $cases = [
            'pos.courier_cash_receive.422.exceeds_due' => $this->tillReceive($this->courier, '50001'),
            'pos.courier_cash_receive.422.nothing_to_hand_over' => $this->tillReceive($this->second, '100'),
        ];
        foreach ($cases as $name => $answer) {
            $this->assertSame(CourierContract::fixture($name)['status'], $answer->status(), $name);
            CourierContract::assertMatches($name, $answer->json());
            $this->assertSame(CourierContract::response($name)['data']['reason'], $answer->json('data.reason'));
        }
        // Somebody who delivers and stands at the till
        $this->owes($this->manager, '5000');
        $self = $this->posAs($this->manager, 'POST', "/courier-cash/{$this->manager->id}/receive", ['counted_amount' => '1000', 'shift_uuid' => $this->shift->uuid]);
        CourierContract::assertMatches('pos.courier_cash_receive.422.self_receive', $self->assertStatus(422)->json());
        $this->assertSame('self_receive', $self->json('data.reason'));
        foreach (['0', '-5', '0.001'] as $amount) {
            $this->tillReceive($this->courier, $amount)->assertStatus(422);
        }
        $this->tillReceive($deliverer, '1000')->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
        $this->assertSame([0, 0], [$this->movements(), CourierCashHandover::query()->count()]);
        $this->assertSame('100000.00', $this->expected());
    }

    public function test_the_drawer_takes_and_gives_whole_som_only(): void
    {
        $this->accepted();
        $this->owed($this->second, '15000');
        $this->tillReceive($this->courier, '30000.50')->assertStatus(422)->assertJsonPath('errors.counted_amount.0', WholeSom::MESSAGE);
        $this->tillPayout($this->second, '100.50')->assertStatus(422)->assertJsonPath('errors.amount.0', WholeSom::MESSAGE);
        $this->assertSame(0, $this->movements());
        $this->tillReceive($this->courier, '30000.00')->assertOk();
        $this->tillPayout($this->second, '15000')->assertOk();
        $this->paired();
    }

    /** The key is released by a refusal: the same one comes again with the manager's token. */
    public function test_a_cashier_without_the_permission_needs_a_managers_pin(): void
    {
        $this->accepted();
        $this->withoutCashInOut();
        $key = (string) Str::uuid();
        $refused = $this->tillReceive($this->courier, '20000', [], $key)->assertStatus(403);
        $this->assertSame(CourierContract::response('pos.courier_cash_receive.403.approval_required'), $refused->json());
        $this->assertSame([0, '0.00'], [$this->movements(), $this->balance()]);

        // A token of another permission, or none at all
        $this->tillReceive($this->courier, '20000', ['approval_token' => $this->approval('orders.discount')], $key)->assertStatus(403)->assertJsonPath('data.reason', 'approval_wrong_permission');
        $token = $this->approval('pos.cash_in_out');
        // Refused for the sum before the approval is looked at: the manager is not asked twice
        $this->tillReceive($this->courier, '90000', ['approval_token' => $token])->assertStatus(422)->assertJsonPath('data.reason', 'exceeds_due');
        $done = $this->tillReceive($this->courier, '20000', ['approval_token' => $token], $key)->assertOk();
        $movement = CashMovement::query()->where('category', 'courier')->sole();
        $this->assertSame([$this->manager->id, $this->cashier->id], [$movement->approved_by, $movement->user_id]);
        $this->assertNotNull(PosApproval::query()->where('permission', 'pos.cash_in_out')->sole()->used_at);

        // One approval, one hand-over; the lost answer needs none
        $this->tillReceive($this->courier, '10000', ['approval_token' => $token])->assertStatus(403)->assertJsonPath('data.reason', 'approval_used');
        $this->assertSame($done->json(), $this->tillReceive($this->courier, '20000', ['approval_token' => $token], $key)->assertOk()->json());
        $this->tillPayout($this->courier, '20000')->assertStatus(403)->assertJsonPath('data.reason', 'approval_required')->assertJsonPath('data.permission', 'pos.cash_in_out');
        $this->tillPayout($this->courier, '20000', ['approval_token' => $this->approval('pos.cash_in_out')])->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->paired();
    }

    public function test_nobody_approves_their_own_cash(): void
    {
        // A manager who delivers too, and whose PIN approves
        $this->owes($this->manager, '50000');
        $this->withoutCashInOut();
        $this->tillReceive($this->manager, '50000', ['approval_token' => $this->approval('pos.cash_in_out')])->assertStatus(422)->assertJsonPath('data.reason', 'self_receive');
        $this->assertSame([0, '50000.00'], [$this->movements(), $this->balance($this->manager)]);
        $this->assertNull(PosApproval::query()->sole()->used_at);
    }

    public function test_only_an_open_shift_of_the_callers_branch_takes_the_cash(): void
    {
        $this->accepted();
        // Another till of the branch: its own drawer
        $second = $this->pairTerminal($this->owner, $this->branch);
        $other = $this->openShift('0', $second['device']);
        $this->tillReceive($this->courier, '10000', ['shift_uuid' => $other->uuid])->assertOk();
        $this->assertSame(['100000.00', '10000.00'], [$this->expected(), $this->expected($other)]);

        $elsewhere = $this->pairTerminal($this->owner, $this->otherBranch);
        $away = $this->openShift('0', $elsewhere['device'], $this->makeStaff(UserRole::CASHIER, $this->otherBranch));
        $strangers = $this->makeStore('Boshqa');
        $branch = $this->makeBranch($strangers, 'Boshqa filial');
        $theirOwner = $this->makeStaff(UserRole::OWNER, null, $strangers);
        $foreign = $this->openShift('0', $this->pairTerminal($theirOwner, $branch)['device'], $this->makeStaff(UserRole::CASHIER, $branch, $strangers));
        foreach ([$away->uuid, $foreign->uuid, (string) Str::uuid()] as $uuid) {
            $this->tillReceive($this->courier, '1000', ['shift_uuid' => $uuid])->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
            $this->tillPayout($this->courier, '1000', ['shift_uuid' => $uuid])->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
            $this->pos('GET', "/shifts/{$uuid}/courier-cash")->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
        }
        // I-17: another store's courier
        $this->tillReceive($this->makeStaff(UserRole::COURIER, $branch, $strangers), '1000')->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
        // The owner is of every branch
        $this->posAs($this->owner, 'POST', "/courier-cash/{$this->courier->id}/receive", ['counted_amount' => '5000', 'shift_uuid' => $away->uuid])->assertOk();
        $this->assertSame((int) $this->otherBranch->id, CourierCashHandover::query()->latest('id')->firstOrFail()->branch_id);

        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk();
        foreach ([$this->tillReceive($this->courier, '1000'), $this->tillPayout($this->courier, '1000')] as $closed) {
            $this->assertSame(CourierContract::response('pos.courier_cash_receive.409.shift_closed'), $closed->assertStatus(409)->json());
        }
        $this->paired();
    }

    /** I-6: one key, one hand-over, one movement, on whichever screen it comes. */
    public function test_a_key_is_one_movement_at_the_till_and_in_the_mini_app(): void
    {
        $this->accepted();
        Event::fake([CourierCashChanged::class, ShiftChangedBroadcast::class]);
        [$key, $theirs] = [(string) Str::uuid(), (string) Str::uuid()];
        $first = $this->tillReceive($this->courier, '10000', [], $key)->assertOk();
        $this->assertSame($first->json(), $this->tillReceive($this->courier, '10000', [], $key)->assertOk()->json());
        // The answer was lost before the middleware could keep it, and the shift closed meanwhile
        DB::table('idempotency_keys')->delete();
        $this->shift->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->assertSame($first->json(), $this->tillReceive($this->courier, '10000', [], $key)->assertOk()->json());
        $this->shift->forceFill(['status' => 'open', 'closed_at' => null])->save();
        $this->receive($this->courier, '10000', $key)->assertOk()->assertJsonPath('data.handover_uuid', $first->json('data.handover_uuid'));
        $this->assertSame([1, '-10000.00'], [$this->movements(), $this->balance()]);
        Event::assertDispatchedTimes(CourierCashChanged::class, 1);
        Event::assertDispatchedTimes(ShiftChangedBroadcast::class, 1);

        // The Mini App first: that cash never went through this drawer
        $there = $this->receive($this->courier, '5000', $theirs)->assertOk();
        $this->tillReceive($this->courier, '5000', [], $theirs)->assertOk()->assertJsonPath('data.handover_uuid', $there->json('data.handover_uuid'))->assertJsonPath('data.cash_movement_uuid', '');
        // Other money under a used key is a definite no: the till would send a 409 without a reason for ever
        DB::table('idempotency_keys')->delete();
        $this->tillReceive($this->courier, '7000', [], $key)->assertStatus(409)->assertJsonPath('data.reason', 'key_used');
        $this->assertSame([1, '110000.00'], [$this->movements(), $this->expected()]);
        $this->paired();
    }

    public function test_the_category_is_the_hand_overs_alone(): void
    {
        $this->accepted();
        foreach (['cash_in', 'cash_out', 'wage', 'purchase'] as $type) {
            $answer = $this->pos('POST', "/shifts/{$this->shift->uuid}/cash-movements", ['type' => $type, 'category' => 'courier', 'amount' => '1000', 'note' => 'Kuryer', 'employee_id' => $this->courier->id])
                ->assertStatus(422)->assertJsonPath('data.reason', 'movement_category_invalid');
            $this->assertNotContains('courier', $answer->json('data.categories'));
        }
        $this->tillReceive($this->courier, '10000')->assertOk();
        // Nor does the movement go away from under its hand-over
        $this->expectException(QueryException::class);
        DB::transaction(fn () => CashMovement::query()->where('category', 'courier')->delete());
    }

    public function test_the_owner_hears_of_a_large_payout_and_the_accountant_reads_its_name(): void
    {
        $this->owed($this->courier, '60000');
        $telegram = new FakeTelegramMessenger();
        $this->app->instance(TelegramMessenger::class, $telegram);
        $this->branch->forceFill(['pos_settings' => ['alerts' => ['cash_out_amount' => '50000']]])->save();
        $this->tillPayout($this->courier, '60000', ['note' => 'Shaxsiy izoh'])->assertOk();
        $told = array_values(array_filter($telegram->sent, fn (array $sent) => $sent['chat'] === (string) $this->owner->telegram_id && str_contains($sent['text'], 'Kassadan')));
        $this->assertCount(1, $told);
        foreach (["Kassadan pul chiqarildi: 60 000 so'm", 'Sabab: kuryerga qaytarildi', "Xodim: {$this->courier->name}", "Kim: {$this->cashier->name}"] as $line) {
            $this->assertStringContainsString($line, $told[0]['text']);
        }
        $this->assertStringNotContainsString('Shaxsiy izoh', $told[0]['text']);
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['20000' => 2]])->assertOk();
        $day = $this->shift->refresh()->business_date->toDateString();
        $export = app(AccountingExport::class)->build($this->store->refresh(), $this->branch->refresh(), $day, $day);
        $this->assertSame([['cash_out', 'Kuryerlarga qaytarildi (xarajat emas)', '60000.00', $this->courier->name]], array_map(fn (array $row) => [$row['type'], $row['category_label'], $row['amount'], $row['employee']], $export['movements']['rows']));
    }

    public function test_who_may_ask(): void
    {
        foreach ([$this->waiter, $this->courier] as $nobody) {
            foreach ([['GET', '/courier-cash'], ['POST', "/courier-cash/{$this->second->id}/receive"], ['POST', "/courier-cash/{$this->second->id}/payout"], ['GET', "/shifts/{$this->shift->uuid}/courier-cash"]] as [$method, $path]) {
                $this->assertNull($this->posAs($nobody, $method, $path, ['counted_amount' => '1', 'amount' => '1', 'shift_uuid' => $this->shift->uuid])->assertStatus(403)->json('data.reason'));
            }
        }
        $this->withBearer($this->cashierToken);
        foreach (['receive' => 'counted_amount', 'payout' => 'amount'] as $way => $field) {
            $this->postJson("/api/v1/pos/courier-cash/{$this->courier->id}/{$way}", [$field => '1000', 'shift_uuid' => $this->shift->uuid])->assertStatus(428)->assertJsonPath('data.reason', 'idempotency_key_required');
        }
    }
}
