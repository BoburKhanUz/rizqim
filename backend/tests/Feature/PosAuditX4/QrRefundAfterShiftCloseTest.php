<?php

namespace Tests\Feature\PosAuditX4;

use App\Domain\Pos\QrPayments\QrRefundStatus;
use App\Domain\Pos\Reports\HourlySales;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Models\Payment;
use App\Models\PosQrPayment;
use App\Models\PosQrRefundAttempt;
use App\Models\PosRefund;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Feature\PosQr\PosQrFixtures;
use Tests\TestCase;

/**
 * Audit au1 F3: a QR refund the provider did not answer (`unknown`) and the minute job settles after the shift was
 * closed. The frozen Z of that shift cannot take it any more, so the refund joins the till's open shift (keeping the
 * shift it came from), or waits, marked late, for the till's next shift: every report that reads pos_refunds by
 * shift (X/Z, the day report, hourly sales, pay statements) sees it once, in the same place. Closing a shift warns
 * about QR refunds still without an answer and never refuses for them.
 */
class QrRefundAfterShiftCloseTest extends TestCase
{
    use PosQrFixtures;
    use RefreshDatabase;

    private PosShift $first;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQr();
        $this->first = $this->openShift();
    }

    private function fakeHttp(array|\Closure $fake): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake($fake);
    }

    /**
     * A Click QR payment whose refund Click did not answer; the shift is then closed (Z).
     *
     * @return array<string, mixed>  the Z report
     */
    private function unknownRefundThenZ(): array
    {
        [, $bill] = $this->billed();
        $qr = $this->qrModel($this->qr($bill, 'click')->json('data.qr.uuid'));
        $this->click(0, $qr)->assertJsonPath('error', 0);
        $this->click(1, $qr)->assertJsonPath('error', 0);
        $this->fakeHttp(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
        $payment = Payment::findOrFail($qr->refresh()->payment_id);
        $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '143000', 'reason' => 'Mijoz qaytardi', 'approval_token' => $this->approval('pos.refund')])
            ->assertStatus(409)->assertJsonPath('data.reason', 'qr_refund_unknown');

        // The X report warns before the Z
        $x = $this->pos('GET', "/shifts/{$this->first->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame(['count' => 1, 'amount' => '143000.00'], $x['refunds']['pending_qr']);

        // The Z is never refused for it: the warning is kept on it
        $z = $this->pos('POST', "/shifts/{$this->first->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk()->json('data.summary');
        $this->assertSame(['count' => 1, 'amount' => '143000.00'], $z['refunds']['pending_qr']);
        $this->assertSame(0, $z['refunds']['count']);
        $this->assertSame('0.00', $z['sales']['refunded']);

        return $z;
    }

    private function clickReversed(): void
    {
        $this->travel(2)->minutes();
        $this->fakeHttp(['api.click.uz/*/payment/status/*' => Http::response(['error_code' => 0, 'payment_id' => 7700001, 'payment_status' => -99])]);
        $this->artisan('pos:expire-qr-payments')->assertSuccessful();
        $this->assertSame(QrRefundStatus::REFUNDED, PosQrRefundAttempt::sole()->status);
    }

    public function test_a_qr_refund_settled_after_the_z_joins_the_tills_open_shift(): void
    {
        $z = $this->unknownRefundThenZ();
        $second = $this->openShift('0');

        $this->clickReversed();

        $refund = PosRefund::sole();
        $this->assertSame((int) $second->id, (int) $refund->shift_id);
        $this->assertSame((int) $this->first->id, (int) $refund->origin_shift_id);

        // The frozen Z is still right: nothing of the closed shift changed (built again, it gives the same refunds)
        $again = app(ShiftReport::class)->build($this->first->refresh());
        $this->assertSame($z['refunds']['count'], $again['refunds']['count']);
        $this->assertSame($z['sales']['refunded'], $again['sales']['refunded']);
        $this->assertSame(['count' => 0, 'amount' => '0.00'], $again['refunds']['pending_qr']);

        // The open shift's X shows it, marked as a refund of an earlier shift
        $x = $this->pos('GET', "/shifts/{$second->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame(1, $x['refunds']['count']);
        $this->assertSame('143000.00', $x['sales']['refunded']);
        $this->assertSame(['count' => 1, 'amount' => '143000.00'], \Illuminate\Support\Arr::only($x['refunds']['late'], ['count', 'amount']));
        $this->assertSame([['method' => 'qr', 'count' => 1, 'amount' => '143000.00']], $x['refunds']['by_method']);

        // The sum of the shift reports (the day report, the accountant's workbook) and the reports that read
        // pos_refunds by shift (hourly sales, pay statements) agree: 143 000 refunded, once
        $shifts = PosShift::orderBy('id')->get();
        $byReports = $shifts->sum(fn (PosShift $shift) => (float) ($shift->summary['sales']['refunded'] ?? app(ShiftReport::class)->build($shift)['sales']['refunded']));
        $this->assertSame(143000.0, $byReports);
        $this->assertSame('143000.00', \App\Support\Money::of(PosRefund::whereIn('shift_id', $shifts->pluck('id'))->sum('amount'))->toString());
    }

    public function test_with_no_shift_open_the_refund_waits_marked_late_for_the_tills_next_shift(): void
    {
        $this->unknownRefundThenZ();

        $this->clickReversed();

        $refund = PosRefund::sole();
        $this->assertNull($refund->shift_id);
        $this->assertSame((int) $this->first->id, (int) $refund->origin_shift_id);
        $this->assertSame('issued', $refund->fiscal_status, (string) $refund->fiscal_error);

        // The till's next shift takes it as it opens
        $second = $this->openShift('0');
        $this->assertSame((int) $second->id, (int) $refund->refresh()->shift_id);
        $x = $this->pos('GET', "/shifts/{$second->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame(['count' => 1, 'amount' => '143000.00'], \Illuminate\Support\Arr::only($x['refunds']['late'], ['count', 'amount']));
        $this->assertSame('143000.00', $x['sales']['refunded']);
        // Not cash: the drawer is not touched
        $this->assertSame('0.00', $x['cash']['expected']);
    }

    /** Review L (LH 4): asked on today's shift for yesterday's QR payment: through the provider, never in cash, on today's report. */
    public function test_a_closed_shifts_qr_payment_goes_back_through_its_provider_on_the_open_shift(): void
    {
        [, $bill] = $this->billed();
        $qr = $this->qrModel($this->qr($bill, 'click')->json('data.qr.uuid'));
        $this->click(0, $qr)->assertJsonPath('error', 0);
        $this->click(1, $qr)->assertJsonPath('error', 0);
        $payment = Payment::findOrFail($qr->refresh()->payment_id);
        $this->pos('POST', "/shifts/{$this->first->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk();
        $second = $this->openShift('0');
        $this->fakeHttp(['api.click.uz/*/payment/reversal/*' => Http::response(['error_code' => 0, 'payment_id' => 7700001])]);
        $data = ['payment_uuid' => $payment->uuid, 'amount' => '143000', 'reason' => 'Mijoz qaytardi', 'approval_token' => $this->approval('pos.refund')];

        $this->pos('POST', '/refunds', $data + ['method' => 'cash'])->assertStatus(422)->assertJsonPath('data.reason', 'refund_method_invalid');
        $this->pos('POST', '/refunds', $data)->assertCreated()->assertJsonPath('data.method', 'qr');

        $refund = PosRefund::sole();
        $this->assertSame([(int) $second->id, (int) $this->first->id], [(int) $refund->shift_id, (int) $refund->origin_shift_id]);
        $this->assertSame(1, app(ShiftReport::class)->build($second)['refunds']['late']['count']);
        $this->assertSame(0, app(ShiftReport::class)->build($this->first->refresh())['refunds']['count']);
    }
}
