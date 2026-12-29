<?php

// Phase 7, K3-L (load.mjs, cfg `geo`): php setup.php <phones> <watched> <store id>
// The couriers on shift, their tokens and the customers who watch them, as JSON on stdout. Run by load.mjs with the kit's
// environment (env.sh with GEO=1) on the kit's own database, never another.
//
// <watched> couriers are real to the last row: a store with both flags on, an open shift, one order on the way each, its
// customer signed in; their orders are moved by the product's own OrderStatusService. The other phones have a token and a
// permission key and no rows: the route of the positions opens no PostgreSQL (EnsureIngest), so to it they are the same.
$backend = getenv('BACKEND') ?: dirname(__DIR__, 4) . '/backend';
require $backend . '/vendor/autoload.php';
$app = require $backend . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Courier\Tracking\IngestToken;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, $e::class . ': ' . $e->getMessage() . "\n");
    exit(1);
});
[$phones, $watched] = [(int) $argv[1], (int) $argv[2]];
if (!str_contains((string) config('database.connections.pgsql.database'), 'scale')) {
    fwrite(STDERR, "refusing to work: not a database of this kit\n");
    exit(1);
}
if (!Gps::serverEnabled()) {
    fwrite(STDERR, "the positions are off: run with GEO=1 (env.sh)\n");
    exit(1);
}

$store = Store::findOrFail((int) $argv[3]);
$branch = Branch::query()->where('store_id', $store->id)->orderBy('id')->firstOrFail();
$owner = User::query()->where('store_id', $store->id)->where('role', UserRole::OWNER->value)->firstOrFail();
$variant = DB::table('product_variants')->whereIn('product_id', DB::table('products')->where('store_id', $store->id)->select('id'))->orderBy('id')->value('id');
CourierSettings::forStore((int) $store->id)->fill(['offer_mode' => 'assign', 'cash_limit' => '1000000.00'])->save();
Feature::for($store)->activate([Features::COURIER_APP, Features::COURIER_GPS]);

$run = Str::lower(Str::random(6));
$serial = (int) DB::table('users')->max('id');
$person = function (array $more) use (&$serial): User {
    return User::create($more + ['phone' => '+99877' . str_pad((string) (++$serial % 10_000_000), 7, '0', STR_PAD_LEFT), 'password' => '-']);
};
[$lat, $lng] = [(float) $branch->latitude, (float) $branch->longitude];
$out = ['store' => $store->id, 'phones' => [], 'watched' => []];
for ($i = 0; $i < $watched; $i++) {
    $courier = $person(['name' => "Kuryer {$i}", 'store_id' => $store->id, 'branch_id' => $branch->id, 'role' => UserRole::COURIER->value, 'telegram_id' => null]);
    $device = Device::forceCreate(['uuid' => (string) Str::uuid(), 'type' => DeviceType::COURIER->value, 'name' => "scale-{$run}", 'user_id' => $courier->id]);
    $shift = CourierShift::forceCreate(['uuid' => (string) Str::uuid(), 'store_id' => $store->id, 'branch_id' => $branch->id, 'courier_id' => $courier->id, 'device_id' => $device->id, 'started_at' => now()]);
    app(CourierShifts::class)->keepKey($shift, (int) $device->id);
    $customer = $person(['name' => "Mijoz {$i}"]);
    $order = Order::create(['store_id' => $store->id, 'branch_id' => $branch->id, 'user_id' => $customer->id, 'status' => OrderStatus::READY, 'order_type' => 'delivery',
        'payment_method' => 'cash', 'total_price' => 50000, 'delivery_price' => 0, 'commission_amount' => 5000,
        'shipping_address' => ['address' => 'Sinov 1', 'latitude' => $lat + 0.02, 'longitude' => $lng + 0.02]]);
    OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant, 'product_name' => 'Sinov', 'variant_name' => 'Sinov', 'quantity' => 1, 'unit_price' => 50000, 'total_price' => 50000, 'stock_taken' => 1]);
    app(OrderStatusService::class)->transition($order, OrderStatus::COURIER_ASSIGNED, $owner, ['courier_id' => $courier->id]);
    app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::ON_THE_WAY, $owner);
    if (Delivery::query()->where('order_id', $order->id)->firstOrFail()->state !== DeliveryState::PICKED_UP) {
        throw new RuntimeException('the order did not leave the store');
    }
    $out['phones'][] = IngestToken::issue($shift)['token'];
    $out['watched'][] = ['order' => $order->refresh()->uuid, 'token' => $customer->createToken('scale-watcher')->plainTextToken];
}
for ($i = $watched; $i < $phones; $i++) {
    $shift = (new CourierShift)->forceFill(['id' => 800_000_000 + $i, 'courier_id' => 800_000_000 + $i, 'store_id' => $store->id, 'device_id' => 800_000_000 + $i]);
    app(ShiftKey::class)->put($shift);
    $out['phones'][] = IngestToken::issue($shift)['token'];
}
echo json_encode($out + ['lat' => $lat, 'lng' => $lng]), "\n";
