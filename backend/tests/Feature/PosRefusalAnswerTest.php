<?php

namespace Tests\Feature;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Pos\Accounts\CustomerAccountException;
use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Booking\BookingException;
use App\Domain\Pos\Orders\PosOrderException;
use App\Domain\Pos\Sync\PosSyncException;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Order;
use App\Models\PosWaitlistEntry;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PosHostess\PosHostessFixtures;
use Tests\TestCase;

/**
 * A POS rule that refuses an action answers the till itself, whoever forgot to catch it: "Keldi" and the waitlist's
 * "open the order" on a room that is taken answered 500 with nothing in the log. And what does end as a 500 is logged.
 */
class PosRefusalAnswerTest extends TestCase
{
    use PosHostessFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpRestaurantFloor();
    }

    public function test_arriving_at_a_taken_room_is_refused_with_its_reason_and_changes_nothing(): void
    {
        $uuid = (string) $this->pos($this->owner, 'POST', '/pos/bookings', [
            'branch_id' => $this->branch->id, 'dining_table_id' => $this->room->id, 'starts_at' => now()->addHour()->toJSON(),
            'guests_planned' => 4, 'contact_name' => 'Jamshid', 'confirm' => true,
        ])->assertCreated()->json('data.uuid');
        $other = $this->occupy();
        $before = Booking::where('uuid', $uuid)->firstOrFail()->getAttributes();
        Exceptions::fake();

        $key = (string) Str::uuid();
        $this->pos($this->owner, 'POST', "/pos/bookings/{$uuid}/arrive", ['guests' => 4], $key)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.reason', 'table_occupied')
            ->assertJsonPath('message', fn (string $message) => $message === 'Xona band: unda ochiq buyurtma bor. Boshqa xonani tanlang.');

        $this->assertSame($before, Booking::where('uuid', $uuid)->firstOrFail()->getAttributes());
        $this->assertSame([$other->id], Order::pluck('id')->all());
        $this->assertSame(0, BookingPayment::whereNotNull('order_id')->count());
        Exceptions::assertNothingReported();

        // The room is free again: the same request goes through (the refusal did not use its key up)
        $other->forceFill(['status' => 'canceled'])->save();
        $this->pos($this->owner, 'POST', "/pos/bookings/{$uuid}/arrive", ['guests' => 4], $key)
            ->assertOk()->assertJsonPath('data.booking.status', 'arrived');
    }

    public function test_seating_from_the_waitlist_with_an_order_in_a_taken_room_is_refused_and_the_party_still_waits(): void
    {
        $uuid = (string) $this->pos($this->hostess, 'POST', '/pos/waitlist', ['guest_name' => 'Akmal', 'party_size' => 4])->assertCreated()->json('data.uuid');
        $other = $this->occupy();
        Exceptions::fake();

        $this->pos($this->owner, 'POST', "/pos/waitlist/{$uuid}/seat", ['dining_table_id' => $this->room->id, 'open_order' => true])
            ->assertStatus(422)->assertJsonPath('data.reason', 'table_occupied');

        $entry = PosWaitlistEntry::where('uuid', $uuid)->firstOrFail();
        $this->assertSame('waiting', $entry->status->value);
        $this->assertNull($entry->dining_table_id);
        $this->assertSame([$other->id], Order::pluck('id')->all());
        Exceptions::assertNothingReported();
    }

    /** @return array<string, array{0: \Throwable, 1: int, 2: array<string, mixed>}> */
    public static function refusals(): array
    {
        return [
            'order' => [PosOrderException::versionConflict(7), 409, ['reason' => 'version_conflict', 'version' => 7]],
            'bill' => [new PosActionException('has_payments', 'Matn', 409), 409, ['reason' => 'has_payments']],
            'booking' => [new BookingException('Matn', 'booking_conflict', 409), 409, ['reason' => 'booking_conflict']],
            'account' => [new CustomerAccountException('Matn', 'credit_limit', 422), 422, ['reason' => 'credit_limit']],
            'fiscal' => [new FiscalException('mxik_missing', 'Matn'), 422, ['reason' => 'mxik_missing']],
            'sync' => [new PosSyncException('op_id_conflict', 'Matn', ['op_id' => 'x']), 409, ['reason' => 'op_id_conflict', 'op_id' => 'x']],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('refusals')]
    public function test_a_refusal_nobody_caught_answers_for_itself_and_is_not_logged(\Throwable $e, int $status, array $data): void
    {
        Exceptions::fake();
        Route::get('/api/v1/test-refusal', fn () => throw $e);

        $response = $this->getJson('/api/v1/test-refusal')->assertStatus($status)
            ->assertJsonPath('success', false)->assertJsonPath('message', $e->getMessage());
        foreach ($data as $key => $value) {
            $response->assertJsonPath("data.{$key}", $value);
        }

        Exceptions::assertNothingReported();
    }

    #[DataProvider('refusals')]
    public function test_a_refusal_outside_the_api_ends_as_a_500_and_is_logged(\Throwable $e): void
    {
        Exceptions::fake();
        Route::get('/test-refusal', fn () => throw $e);

        $this->get('/test-refusal')->assertStatus(500);

        Exceptions::assertReported($e::class);
    }

    /** @return array<string, array{0: \Throwable}> */
    public static function failures(): array
    {
        return [
            'an order rule' => [new PosOrderException('Matn', 500, 'x')],
            'a bill rule' => [new PosActionException('photo_failed', 'Matn', 500)],
            'a fiscal rule' => [new FiscalException('x', 'Matn', status: 503)],
            'abort(500)' => [new \Symfony\Component\HttpKernel\Exception\HttpException(500, 'Matn')],
        ];
    }

    #[DataProvider('failures')]
    public function test_what_ends_as_a_server_error_is_logged(\Throwable $e): void
    {
        Exceptions::fake();
        Route::get('/api/v1/test-refusal', fn () => throw $e);

        $this->getJson('/api/v1/test-refusal')->assertServerError();

        Exceptions::assertReported($e::class);
    }

    public function test_the_answers_of_the_framework_are_still_not_logged(): void
    {
        foreach ([403, 404, 503] as $status) {
            $this->assertFalse(app(ExceptionHandler::class)->shouldReport(new \Symfony\Component\HttpKernel\Exception\HttpException($status)));
        }
    }

    /** Another party's open order in the room. */
    private function occupy(): Order
    {
        return $this->openedOrder($this->openPos($this->owner, $this->room, 2));
    }
}
