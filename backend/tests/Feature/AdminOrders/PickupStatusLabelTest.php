<?php

namespace Tests\Feature\AdminOrders;

use App\Enums\OrderStatus;
use App\Models\Complaint;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

/**
 * A `delivered` order nobody carried (a pickup collected at the counter, a dine-in order served in the hall) reads
 * "Topshirildi" on RIZQIM's screens, on the staff's card, in both exports and in the refusals; a delivery order keeps
 * "Yetkazildi".
 */
class PickupStatusLabelTest extends TestCase
{
    use AdminOrdersFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.export.per_minute' => 1000]);
        $this->setUpLifecycleStore();
    }

    #[TestWith(['pickup', 'Topshirildi'])]
    #[TestWith(['dine_in', 'Topshirildi'])]
    #[TestWith(['delivery', 'Yetkazildi'])]
    public function test_every_screen_names_a_delivered_order_by_its_type(string $type, string $label): void
    {
        $order = $this->orderWithHistory(60, ['accepted' => 50, 'ready' => 30, 'delivered' => 10], ['order_type' => $type, 'channel' => 'telegram', 'payment_owner' => 'PLATFORM']);
        $this->paidPayment($order, 'click');
        $complaint = Complaint::create(['user_id' => $this->customer->id, 'order_id' => $order->id, 'type' => 'QUALITY_ISSUE', 'description' => 'Sovuq', 'status' => 'pending']);

        $boss = $this->confirmedSession($this->makeMember());
        $asked = $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->confirmedSession($this->makeMember()), ['amount' => '20000', 'reason' => 'Qisman'])->assertCreated()->json('data');
        $queue = $this->adminJson('GET', '/refund-requests', $boss)->assertOk();
        $this->assertSame($label, $queue->json('data.data.0.order.status_label'), 'refund queue');
        $this->adminJson('POST', "/refund-requests/{$asked['id']}/approve", $boss, ['reason' => 'Tasdiqlandi'])->assertOk();

        $card = $this->adminJson('GET', "/orders/{$order->uuid}", $boss)->assertOk();
        $list = $this->adminJson('GET', '/orders', $boss)->assertOk();
        $owed = $this->adminJson('GET', '/orders/refunds-owed', $boss)->assertOk();
        $user = $this->adminJson('GET', "/users/{$this->customer->id}", $boss)->assertOk();
        $store = $this->adminJson('GET', "/stores/{$this->store->id}", $boss)->assertOk();
        $complained = $this->adminJson('GET', "/complaints/{$complaint->uuid}", $boss)->assertOk();
        $search = $this->adminJson('GET', '/search?q=' . urlencode('#' . $order->short_code), $boss)->assertOk();

        $this->assertSame($label, $card->json('data.status_label'), 'order card');
        $this->assertSame($label, collect($card->json('data.history'))->firstWhere('status', 'delivered')['status_label'], 'order history');
        $this->assertSame($label, $list->json('data.data.0.status_label'), 'order list');
        $this->assertSame($label, $owed->json('data.data.0.status_label'), 'owed refunds');
        $this->assertSame($label, $this->labelOf($user->json('data'), (string) $order->uuid), 'user card');
        $this->assertSame($label, $this->labelOf($store->json('data'), (string) $order->uuid), 'store card');
        $this->assertSame($label, $complained->json('data.order.status_label'), 'complaint card');
        $this->assertStringContainsString($label, (string) collect($search->json('data'))->firstWhere('type', 'order')['subtitle'], 'search');

        $export = $this->adminJson('GET', '/exports/orders', $boss)->assertOk();
        $reader = new Reader();
        $file = $export->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);
        $reader->open($file->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertSame($label, $rows[1][1], 'orders export');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()->assertJsonPath('data.status_label', $label);
        $csv = $this->actingAs($this->owner, 'sanctum')->get('/api/v1/owner/reports/export?report=orders&from=' . now('Asia/Tashkent')->subDay()->toDateString() . '&to=' . now('Asia/Tashkent')->toDateString())
            ->assertOk()->streamedContent();
        $this->assertSame($label, str_getcsv(explode("\n", $csv)[1])[5], 'partner orders CSV');
    }

    #[TestWith(['pickup', 'Topshirildi'])]
    #[TestWith(['dine_in', 'Topshirildi'])]
    #[TestWith(['delivery', 'Yetkazildi'])]
    public function test_the_status_an_admin_may_move_an_order_to_is_named_by_its_type(string $type, string $label): void
    {
        $order = $this->orderWithHistory(60, ['accepted' => 50, $type === 'delivery' ? 'on_the_way' : 'ready' => 30], ['order_type' => $type]);

        $card = $this->adminJson('GET', "/orders/{$order->uuid}", $this->confirmedSession($this->makeMember()))->assertOk();

        $this->assertSame($label, collect($card->json('data.actions.transitions'))->firstWhere('status', OrderStatus::DELIVERED->value)['label']);
    }

    #[TestWith(['pickup', 'Topshirildi'])]
    #[TestWith(['dine_in', 'Topshirildi'])]
    #[TestWith(['delivery', 'Yetkazildi'])]
    public function test_a_refused_move_names_the_finished_order_by_its_type(string $type, string $label): void
    {
        $order = $this->orderWithHistory(60, ['accepted' => 50, 'delivered' => 10], ['order_type' => $type]);

        $this->assertSame(
            "Buyurtmani «{$label}» holatidan «Tayyorlanmoqda» holatiga o'tkazib bo'lmaydi.",
            $this->adminJson('POST', "/orders/{$order->uuid}/status", $this->confirmedSession($this->makeMember()), ['status' => 'preparing', 'reason' => 'Xato bosilgan'])->json('message'),
        );
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'preparing'])
            ->assertJsonPath('message', "Buyurtmani «{$label}» holatidan «Tayyorlanmoqda» holatiga o'tkazib bo'lmaydi.");

        $movedOn = OrderTransitionException::movedOn(OrderStatus::DELIVERED, $order->order_type);
        $this->assertStringContainsString("«{$label}»", $movedOn->getMessage());
        $this->assertSame($label, $movedOn->data['status_label']);
    }

    /**
     * The status_label of the order's row, wherever in the card it sits.
     *
     * @param  array<mixed>  $data
     */
    private function labelOf(array $data, string $uuid): ?string
    {
        if (($data['uuid'] ?? null) === $uuid && isset($data['status_label'])) {
            return $data['status_label'];
        }
        foreach ($data as $value) {
            if (is_array($value) && ($found = $this->labelOf($value, $uuid)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
