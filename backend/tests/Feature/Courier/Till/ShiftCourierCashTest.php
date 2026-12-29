<?php

namespace Tests\Feature\Courier\Till;

use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\Till\ShiftCourierCash;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Enums\UserRole;
use App\Models\CashMovement;
use App\Models\Payment;
use App\Models\PosShift;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AsSchemaOwner;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S3T (docs/PHASE7_K2_PLAN.md 3: I-4, I-5, I-9): the couriers' cash in the figures of a shift, and a shift that needs
 * nothing of theirs.
 */
class ShiftCourierCashTest extends TestCase
{
    use RefreshDatabase;
    use TillFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpTill();
    }

    /** @return array<string, mixed> */
    private function block(?string $uuid = null): array
    {
        $answer = $this->pos('GET', '/shifts/' . ($uuid ?? $this->shift->uuid) . '/courier-cash')->assertOk();
        CourierContract::assertMatches('pos.shift_courier_cash', $answer->json());
        $this->assertSame('OK', $answer->json('message'));

        return $answer->json('data');
    }

    /** A sale of 130 000 in cash. */
    private function sale(): string
    {
        $bill = $this->bill($this->posOrder())->assertCreated()->json('data.bills.0');
        $this->pay($bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->assertOk();

        return (string) $bill['total'];
    }

    /** I-4: X, the close and Z count the couriers' cash, and the block names the same difference. */
    public function test_the_shift_expects_what_the_couriers_brought(): void
    {
        $sold = $this->sale();
        $this->accepted();
        $this->accepted($this->theirs);
        $this->tillReceive($this->courier, '50000')->assertOk();
        $this->tillReceive($this->second, '45000')->assertOk();
        $this->tillPayout($this->second, '15000')->assertOk();
        $expected = Money::of('100000')->plus($sold)->plus('80000')->toString();

        $x = $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame([$expected, '95000.00', '15000.00'], [$x['cash']['expected'], $x['cash']['cash_in'], $x['cash']['cash_out']]);
        $this->assertSame([['cash_in', '50000.00', $this->courier->name], ['cash_in', '45000.00', $this->second->name], ['cash_out', '15000.00', $this->second->name]],
            array_values(array_map(fn (array $row) => [$row['type'], $row['amount'], $row['employee']['name']], array_filter($x['movements'], fn (array $row) => $row['category'] === 'courier'))));
        $block = $this->block();
        $moved = CashMovement::query()->where('shift_id', $this->shift->id)->where('category', 'courier')->get();
        $this->assertSame(Money::sum(...$moved->map(fn (CashMovement $m) => Money::of($m->amount)->times($m->type->sign()))->all())->toString(), Money::of($block['received'])->minus($block['paid_out'])->toString());
        $this->assertSame(['95000.00', '15000.00', '80000.00', []], array_values($block));

        // The block fails: neither report notices
        $this->app->bind(ShiftCourierCash::class, fn () => throw new \RuntimeException('broken'));
        $this->pos('GET', "/shifts/{$this->shift->uuid}/courier-cash")->assertStatus(500);
        $this->assertSame($x['cash'], $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report.cash'));
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['1000' => (int) Money::of($expected)->toFloat() / 1000]])->assertOk();
        $this->assertSame([$expected, $expected, '0.00'], [$this->shift->refresh()->summary['cash']['expected'] ?? null, (string) $this->shift->refresh()->expected_cash, (string) $this->shift->difference]);
        $this->app->offsetUnset(ShiftCourierCash::class);
        $this->assertSame($block, $this->block());
        $this->paired();
    }

    /**
     * "To'landi" is a mark beside the till: undone, it changes no figure of a shift, open or closed. Cash the cashier gave out for it is a
     * movement of its own; back in the drawer it is a `cash_in` of the shift that is open then, and a closed one's Z stays as it was.
     */
    public function test_undoing_the_mark_of_a_couriers_pay_leaves_every_shift_as_it_is(): void
    {
        $this->settings(['pay_mode' => 'per_delivery', 'pay_amount' => '7000']);
        $this->delivered();
        $day = now('Asia/Tashkent')->toDateString();
        $earned = fn () => collect($this->dispatch($this->manager, 'GET', "earnings?from={$day}&to={$day}")->assertOk()->json('data.couriers'))->firstWhere('courier.id', $this->courier->id);
        $mark = fn () => $this->dispatch($this->manager, 'POST', "earnings/{$this->courier->id}/paid", ['from' => $day, 'to' => $day, 'amount' => '7000'])->assertOk();
        $undo = fn () => $this->dispatch($this->manager, 'POST', "earnings/{$this->courier->id}/unpaid", ['paid_at' => $earned()['payments'][0]['paid_at'], 'amount' => '7000', 'reason' => 'Adashib belgilangan'])->assertOk();
        $move = fn (string $type, string $category, array $more = []) => $this->pos('POST', "/shifts/{$this->shift->uuid}/cash-movements", $more + ['type' => $type, 'category' => $category, 'amount' => '7000'])->assertCreated();

        $move('wage', 'daily_wage', ['employee_id' => $this->courier->id]);
        $mark();
        $this->assertSame(['93000.00', 2], [$this->expected(), CashMovement::query()->count()]);
        $undo();
        $this->assertSame(['93000.00', 2, '7000.00'], [$this->expected(), CashMovement::query()->count(), $earned()['unpaid']], 'an open shift');

        $mark();
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['1000' => 93]])->assertOk();
        $closed = $this->shift->refresh()->getAttributes();
        $undo();
        $this->assertSame($closed, $this->shift->refresh()->getAttributes(), 'a closed shift');
        $this->shift = $this->openShift('93000');
        $move('cash_in', 'other', ['note' => 'Kuryerdan qaytdi']);
        $this->assertSame(['100000.00', $closed], [$this->expected(), PosShift::query()->find($closed['id'])->getAttributes()]);
    }

    /** Money given back to a courier was never the store's: the owner's messages show it apart, and never as an expense. */
    public function test_cash_given_back_to_a_courier_does_not_read_as_an_expense(): void
    {
        $this->accepted($this->theirs);
        $this->tillReceive($this->second, '45000')->assertOk();
        $this->tillPayout($this->second, '15000')->assertOk();
        $summary = fn () => app(ShiftOwnerSummary::class)->text($this->shift->refresh(), $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report'));
        $day = fn () => app(DayReportText::class)->render(app(DayReport::class)->build($this->store, app(DayReport::class)->branchesOf($this->store), $this->shift->business_date->toDateString()));
        $this->assertStringContainsString("Kassadan chiqim: 0 so'm\nKuryerlarga qaytarildi (xarajat emas): 15 000 so'm", $summary());
        $this->assertStringNotContainsString('Kassadan chiqim', $day());
        $this->assertStringContainsString('Kuryerlarga qaytarildi (xarajat emas): 15 000', $day());

        // Beside a real expense: neither its sum nor its name
        $this->pos('POST', "/shifts/{$this->shift->uuid}/cash-movements", ['type' => 'cash_out', 'category' => 'supplies', 'amount' => '7000', 'note' => 'Salfetka'])->assertCreated();
        $this->assertStringContainsString("Kassadan chiqim: 7 000 so'm\nKuryerlarga qaytarildi (xarajat emas): 15 000 so'm", $summary());
        $this->assertStringContainsString("Kassadan chiqim: 7 000 (xo'jalik mollari 7 000)\nKuryerlarga qaytarildi (xarajat emas): 15 000", $day());
    }

    /** What a courier paid in ahead is not what the store owes them, until the food is back. */
    public function test_the_block_tells_the_money_paid_ahead_from_a_debt(): void
    {
        $this->assertSame(['0.00', '0.00', '0.00', []], array_values($this->block()));
        $mine = $this->accepted();
        $this->tillReceive($this->courier, '50000')->assertOk();
        $this->assertSame(['50000.00', []], [$this->block()['prepaid_undelivered'], $this->block()['outstanding']]);
        // The food in hand, then delivered: nothing is left
        $this->applied($this->phone, 'picked_up', $mine);
        $this->assertSame(['50000.00', []], [$this->block()['prepaid_undelivered'], $this->block()['outstanding']]);
        $this->applied($this->phone, 'delivered', $mine);
        $this->assertSame(['0.00', []], [$this->block()['prepaid_undelivered'], $this->block()['outstanding']]);

        // One owes, the other is owed more than their food explains
        app(CashOffice::class)->charge($this->store->id, $this->courier->id, Money::of('60000'), 'Qarz', null, $this->owner);
        $theirs = $this->accepted($this->theirs);
        $this->tillReceive($this->second, '50000')->assertOk();
        $this->accepted($this->theirs, ['total_price' => 20000]);
        $this->tillReceive($this->second, '20000')->assertOk();
        $this->setStatus($theirs->order, $this->owner, 'canceled')->assertOk();
        $block = $this->block();
        $this->assertSame('20000.00', $block['prepaid_undelivered']);
        $this->assertEquals([$this->courier->id => '60000.00', $this->second->id => '-50000.00'], array_column(array_map(fn (array $row) => [$row['courier']['id'], $row['balance']], $block['outstanding']), 1, 0));
        // Another shift: its own movements, the same couriers
        $other = $this->openShift('0', $this->pairTerminal($this->owner, $this->branch)['device']);
        $this->assertSame(['0.00', '0.00', '20000.00', $block['outstanding']], array_values($this->block($other->uuid)));
        // A manager who only reads reports may ask too
        $this->posAs($this->manager, 'GET', "/shifts/{$this->shift->uuid}/courier-cash")->assertOk();
    }

    public function test_the_block_and_the_list_ask_as_much_for_many_couriers_as_for_one(): void
    {
        $count = function (): array {
            $asked = [];
            foreach (["/shifts/{$this->shift->uuid}/courier-cash", '/courier-cash'] as $path) {
                $this->pos('GET', $path)->assertOk();
                $this->app->forgetScopedInstances();
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->pos('GET', $path)->assertOk();
                $asked[] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }

            return $asked;
        };
        $debt = fn (int $courierId) => app(CashOffice::class)->charge($this->store->id, $courierId, Money::of('1000'), 'Qarz', null, $this->owner);
        $debt($this->courier->id);
        $this->accepted();
        $one = $count();
        foreach (range(1, 12) as $i) {
            $courier = $this->makeStaff(UserRole::COURIER, $this->branch);
            $debt($courier->id);
            $phone = $this->phone($courier);
            $this->startShift($phone)->assertOk();
            $this->accepted($phone);
        }
        $this->assertSame($one, $count());
        $this->assertCount(13, $this->block()['outstanding']);
    }

    /** I-9: delivered after the shift is closed: the courier's debt, and nothing of a closed shift. */
    public function test_cash_delivered_after_the_close_goes_into_the_next_shift(): void
    {
        $this->settings(['cash_limit' => '100000']);
        $delivery = $this->away();
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk();
        $z = $this->shift->refresh()->only(['expected_cash', 'counted_cash', 'difference', 'summary']);
        $this->applied($this->phone, 'delivered', $delivery, [], true);
        $this->assertSame(['collected:50000.00'], $this->lines());
        $this->tillReceive($this->courier, '50000')->assertStatus(409)->assertJsonPath('data.reason', 'shift_closed');
        $this->assertSame($z, $this->shift->refresh()->only(array_keys($z)));
        $this->assertSame([0, '50000.00'], [CashMovement::query()->where('shift_id', $this->shift->id)->where('category', 'courier')->count(), $this->balance()]);

        $closed = $this->shift;
        $this->shift = $this->openShift('0');
        $this->tillReceive($this->courier, '50000')->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->assertSame(['50000.00', '0.00', '50000.00'], [$this->expected(), $this->block($closed->uuid)['received'], $this->block()['received']]);
        $this->paired();
    }

    /** I-5 (D4): the four tables of the couriers' cash are gone, and a till works its whole day. */
    #[AsSchemaOwner]
    public function test_a_till_without_the_couriers_tables(): void
    {
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk();
        // What refers to them goes with them; CASCADE takes the keys alone
        foreach (['courier_cash_entries', 'courier_cash_handovers', 'courier_cash_accounts', 'courier_earnings'] as $table) {
            DB::statement("DROP TABLE {$table} CASCADE");
        }
        $this->pos('POST', '/shifts', ['opening_cash' => '50000'])->assertCreated();
        $uuid = (string) PosShift::query()->where('status', 'open')->sole()->uuid;
        $sold = $this->sale();
        $payment = Payment::query()->latest('id')->firstOrFail();
        $this->assertNotSame([], $this->fiscal->documents, 'the receipt');
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '10000', 'reason' => 'Xato', 'shift_uuid' => $uuid])->assertCreated();
        $this->pos('POST', "/shifts/{$uuid}/cash-movements", ['type' => 'cash_out', 'category' => 'supplies', 'amount' => '5000', 'note' => 'Salfetka'])->assertCreated();
        $expected = Money::of('35000')->plus($sold)->toString();
        $this->assertSame($expected, $this->pos('GET', "/shifts/{$uuid}/x-report")->assertOk()->json('data.report.cash.expected'));
        $this->pos('POST', "/shifts/{$uuid}/close", ['counted_breakdown' => ['1000' => (int) Money::of($expected)->toFloat() / 1000]])->assertOk();
        $this->pos('GET', "/shifts/{$uuid}")->assertOk();
    }
}
