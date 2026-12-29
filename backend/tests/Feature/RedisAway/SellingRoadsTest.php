<?php

namespace Tests\Feature\RedisAway;

use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosSettings;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Services\Telegram\TelegramMessenger;
use App\Support\RedisAway\Outage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosSync\PosSyncFixtures;
use Tests\TestCase;
use Throwable;

class SellingRoadsTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;
    use WithoutRedis;

    /** @var list<array{0: string, 1: int|string, 2: float, 3: string}> */
    private array $roads = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        $this->app->forgetInstance(TelegramMessenger::class);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    /** REDIS_AWAY_PORT: another Redis, e.g. one that accepts and never answers; `none`: the usual array and sync drivers */
    private function away(): void
    {
        $port = getenv('REDIS_AWAY_PORT') ?: '';
        if ($port !== 'none') {
            $this->takeRedisAway($port !== '' ? ['host' => '127.0.0.1', 'port' => (int) $port] : []);
        }
    }

    private function road(string $name, \Closure $request): TestResponse
    {
        $this->newProcess();
        $this->flushHeaders();
        $started = microtime(true);
        $response = $request();
        $ms = (microtime(true) - $started) * 1000;
        $status = $response->getStatusCode();
        $this->roads[] = [$name, $status, $ms, $status >= 400 ? substr($response->getContent() . ($response->exception ? $response->exception::class . $this->where($response->exception) : ''), 0, 400) : ''];
        $this->assertLessThan(300, $status, $name . ': ' . end($this->roads)[3]);

        return $response;
    }

    private function where(Throwable $e): string
    {
        foreach ($e->getTrace() as $frame) {
            if (str_contains($frame['file'] ?? '', '/backend/app/')) {
                return ' @ ' . basename($frame['file']) . ':' . $frame['line'];
            }
        }

        return '';
    }

    public function test_the_tills_and_the_customers_sell_while_redis_is_away(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1',
            'services.telegram.bot_token' => '1:test', 'services.telegram.api_url' => 'https://telegram.test']);
        config(['qr_payments.sandbox' => true, 'qr_payments.simulate' => true]);
        $this->branch->forceFill(['pos_settings' => PosSettings::withFormat($this->branch->pos_settings, FormatProfile::RESTORAN, ['table_service' => true])])->save();
        $second = $this->pairTerminal($this->owner, $this->branch);
        $cashier2 = $this->makeStaff(\App\Enums\UserRole::CASHIER, $this->branch);
        $token2 = $this->pinSession($second, $cashier2);

        $this->away();
        $this->road('PIN sign-in', fn () => $this->bearerJson('POST', "/api/v1/devices/{$second['device']->uuid}/staff-session", $second['token'], ['user_id' => $cashier2->id, 'pin' => '4831']));
        $token2 = $this->pinSession($second, $cashier2);
        $this->road('GET bootstrap', fn () => $this->tillAs('GET', '/pos/bootstrap'));
        $this->road('GET catalog', fn () => $this->tillAs('GET', '/pos/catalog'));
        $this->road('GET floor', fn () => $this->tillAs('GET', '/pos/floor'));
        $this->road('open shift', fn () => $this->tillAs('POST', '/pos/shifts', ['opening_cash' => '1000'], $token2));

        $bills = [];
        foreach (['cash', 'card', 'qr'] as $tender) {
            $order = $this->road("order open ({$tender})", fn () => $this->tillAs('POST', '/pos/orders', ['branch_id' => $this->branch->id, 'channel' => 'pos_takeaway']))->json('data');
            $order = $this->road('  lines', fn () => $this->tillAs('POST', "/pos/orders/{$order['uuid']}/rounds", ['version' => $order['version'], 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => 2]]]))->json('data');
            $order = $this->road('  send to kitchen', fn () => $this->tillAs('POST', "/pos/orders/{$order['uuid']}/send", ['version' => $order['version']]))->json('data');
            $version = \App\Models\Order::where('uuid', $order['uuid'])->value('version');
            $bill = $this->road('  bill', fn () => $this->tillAs('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $version, 'mode' => 'single']))->json('data.bills.0');
            $this->road('  print bill', fn () => $this->tillAs('POST', "/pos/bills/{$bill['uuid']}/print"));
            if ($tender !== 'qr') {
                $this->road("  pay {$tender}", fn () => $this->tillAs('POST', "/pos/bills/{$bill['uuid']}/payments", ['tenders' => [['tender' => $tender, 'amount' => $bill['total']] + ($tender === 'card' ? ['card_type' => 'humo', 'transaction_id' => '777'] : [])]]));
            } else {
                $qr = $this->road('  QR made', fn () => $this->tillAs('POST', "/pos/bills/{$bill['uuid']}/qr", ['provider' => 'click']))->json('data.qr');
                $this->road('  QR paid', fn () => $this->tillAs('POST', "/pos/qr/{$qr['uuid']}/simulate-paid"));
            }
            $bills[] = $bill['uuid'];
        }
        $payment = Payment::where('provider', 'cash')->firstOrFail();
        $approval = $this->road('manager approval', fn () => $this->tillAs('POST', '/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN]))->json('data.token');
        $this->road('refund', fn () => $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '1000', 'reason' => 'Sovuq', 'approval_token' => $approval]));

        $sale = $this->walkInSale();
        $this->road('sync push', fn () => $this->sync($sale['ops']));
        $this->road('sync repeat', fn () => $this->sync($sale['ops']));
        $this->road('sync status (pull)', fn () => $this->bearerJson('GET', '/api/v1/pos/sync/status', $this->till['token']));

        $customer = $this->customer;
        $miniapp = $this->road('Mini App order', fn () => $this->actingAs($customer, 'sanctum')->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/orders', [
            'store_id' => $this->store->id, 'type' => 'pickup', 'branch_id' => $this->branch->id, 'payment_method' => 'cash', 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => 1]],
        ]));
        $uuid = $miniapp->json('data.order_uuid');
        $this->road('Mini App catalog', fn () => $this->actingAs($customer, 'sanctum')->getJson("/api/v1/catalog?store_id={$this->store->id}"));
        $this->road('Mini App my orders', fn () => $this->actingAs($customer, 'sanctum')->getJson("/api/v1/orders"));
        $this->road('staff accepts', fn () => $this->setStatus(\App\Models\Order::where('uuid', $uuid)->firstOrFail(), $this->manager, 'accepted'));
        $this->road('kitchen screen', fn () => $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/staff/kitchen/tickets?branch_id=' . $this->branch->id));
        $this->road('X report', fn () => $this->tillAs('GET', "/pos/shifts/{$this->shift->uuid}/x-report"));
        $this->road('close shift, Z', fn () => $this->tillAs('POST', "/pos/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]]));

        $this->assertPaidOnce($bills);
        $this->assertSame('closed', $this->shift->refresh()->status->value);
        if (getenv('REDIS_AWAY_PORT') === false) {
            // The first request finds Redis gone, the others are told; none waits
            $this->assertLessThan(1500, max(array_column($this->roads, 2)));
            $this->assertSame(Outage::GONE, $this->outage()->state());
        }
    }

    /** @param list<string> $bills */
    private function assertPaidOnce(array $bills): void
    {
        foreach ($bills as $uuid) {
            $bill = OrderBill::where('uuid', $uuid)->firstOrFail();
            $this->assertSame('paid', $bill->status->value);
            $this->assertSame((string) $bill->total, bcadd('0', (string) Payment::where('bill_id', $bill->id)->where('amount', '>', 0)->sum('amount'), 2));
        }
    }

    protected function tearDown(): void
    {
        foreach (getenv('REDIS_AWAY_PRINT') ? $this->roads : [] as [$n, $s, $ms, $why]) {
            fwrite(STDERR, sprintf("%-24s %-6s %7.0f ms  %s\n", $n, $s, $ms, $why));
        }
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }
}
