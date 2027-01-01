<?php

/*
| The store's side of the server check (partner/mobile/tool/server-check.sh): what the customers, the system and the
| clock do. One JSON command a line on stdin, one JSON answer a line on stdout, inside the real application (its
| models, services and settings), on the check's own database. Usage: php staff.php <backend directory>
*/

use App\Actions\Order\CreateOrderAction;
use App\Domain\ClientErrors\ClientErrorLimits;
use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Enums\BranchStatus;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\StopListSubject;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RolePermissionOverride;
use App\Models\StopListEntry;
use App\Models\Store;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Support\Money;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

$backend = $argv[1] ?? '';
require $backend . '/vendor/autoload.php';
$app = require $backend . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::selectOne('select current_database() as name')->name;
if (!$app->environment('e2e') || preg_match('/e2e|testing/', $database) !== 1) {
    fwrite(STDERR, "refusing to work on APP_ENV={$app->environment()}, database {$database}\n");
    exit(1);
}

$serial = (int) DB::table('users')->max('id');
$phone = function () use (&$serial): string {
    return '+99890' . str_pad((string) (7000000 + ++$serial), 7, '0', STR_PAD_LEFT);
};
$order = fn (array $c): Order => Order::query()->where('uuid', $c['order'])->firstOrFail();
// Made or changed by the owner
$ingredient = function (int $store, string $name, string $unit, ?string $price): void {
    $one = Ingredient::firstOrCreate(['store_id' => $store, 'name' => $name]);
    $one->forceFill(['base_unit' => $unit])->save();
    if ($price !== null) {
        app(IngredientPrices::class)->set($one, $price, null, User::query()->where('store_id', $store)->where('role', UserRole::OWNER->value)->firstOrFail());
    }
};

$commands = [
    // A store with its branches and one dish; the app on
    'store' => function (array $c) {
        $store = Store::forceCreate([
            'name' => 'Server Check Burger', 'slug' => 'server-check-' . Str::lower(Str::random(8)), 'status' => 'active', 'is_open' => true,
            'open_time' => '00:00:00', 'close_time' => '00:00:00', 'commission_rate' => 10,
            'payment_settings' => ['cash' => ['enabled' => true], 'click' => ['enabled' => true], 'delivery_enabled' => true, 'pickup_enabled' => true, 'delivery_fee' => 0],
        ]);
        $branches = [];
        for ($i = 0; $i < $c['branches']; $i++) {
            $branches[] = Branch::create(['store_id' => $store->id, 'name' => 'Branch ' . ($i + 1), 'address' => 'Chilonzor 9', 'phone' => '+998712000001',
                'latitude' => 41.311081 + $i * 0.2, 'longitude' => 69.240562, 'radius_km' => 5, 'status' => BranchStatus::ACTIVE->value])->id;
        }
        $category = Category::create(['name' => 'Burgers', 'slug' => 'burgers-' . Str::lower(Str::random(8)), 'is_active' => true]);
        $product = Product::create(['store_id' => $store->id, 'category_id' => $category->id, 'name' => 'Cheeseburger', 'slug' => 'cheeseburger-' . Str::lower(Str::random(8)), 'status' => 'active']);
        ProductVariant::create(['product_id' => $product->id, 'name' => 'Regular', 'price' => 50000, 'stock' => 1000, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        Feature::for($store)->activate(Features::PARTNER_APP);

        return ['id' => $store->id, 'branches' => $branches];
    },
    'app_on' => function (array $c) {
        $store = Store::findOrFail($c['store']);
        $c['on'] ? Feature::for($store)->activate(Features::PARTNER_APP) : Feature::for($store)->deactivate(Features::PARTNER_APP);

        return [];
    },
    // The courier app is on, and the couriers' cash has this limit
    'couriers_on' => function (array $c) {
        $store = Store::findOrFail($c['store']);
        CourierSettings::forStore((int) $store->id)->fill(['cash_limit' => $c['limit']])->save();
        Feature::for($store)->activate(Features::COURIER_APP);

        return [];
    },
    // "Ombor": stock-ins from photos, and the ingredients of the two papers of FakeStockReader
    'stock_photos_on' => function (array $c) use ($ingredient) {
        $feature = Feature::for(Store::findOrFail($c['store']));
        $c['on'] ? $feature->activate(Features::STOCK_PHOTO) : $feature->deactivate(Features::STOCK_PHOTO);
        if (Ingredient::where('store_id', $c['store'])->exists()) {
            return [];
        }
        foreach ([["Go'sht (mol, suyaksiz)", 'kg', '95000'], ['Guruch (lazer)', 'kg', '17500'], ["O'simlik yog'i", 'l', '16800'],
            ['Piyoz', 'kg', '3900'], ['Sabzi', 'kg', '5000'], ['Un (oliy nav)', 'kg', '6100']] as [$name, $unit, $price]) {
            $ingredient($c['store'], $name, $unit, $price);
        }

        return [];
    },
    'ingredient' => function (array $c) use ($ingredient) {
        $ingredient($c['store'], $c['name'], $c['unit'], $c['price']);

        return [];
    },
    'managers_may_not' => function (array $c) {
        RolePermissionOverride::create(['store_id' => $c['store'], 'role' => UserRole::MANAGER->value, 'permission' => $c['permission'], 'allowed' => false]);

        return [];
    },
    // What "Pulni oldim" does, pressed by a manager
    'receive_cash' => function (array $c) {
        $courier = User::findOrFail($c['courier']);
        $manager = User::query()->where('store_id', $courier->store_id)->where('role', UserRole::MANAGER->value)->firstOrFail();
        app(CashDesk::class)->receive(new CashHandover((int) $courier->store_id, (int) $courier->id, Money::of($c['amount']), $manager, (string) Str::uuid()));

        return [];
    },
    // Joined through their invite, with a number they proved by an SMS
    'person' => function (array $c) use ($phone) {
        $number = $c['phone'] ?? $phone();
        $user = User::create([
            'name' => $c['name'], 'phone' => $number, 'password' => bcrypt(Str::random(20)), 'store_id' => $c['store'], 'branch_id' => $c['branch'] ?? null,
            'role' => UserRole::from($c['role'])->value, 'telegram_id' => '7' . Str::padLeft((string) random_int(1, 999999999), 9, '0'),
        ]);
        $user->forceFill(['phone_verified_at' => now()])->save();

        return ['id' => $user->id, 'phone' => $number];
    },
    // A real checkout. One paid online needs a payment service: its order is the row its payment leaves, accepted by the
    // system as then
    'order' => function (array $c) use ($phone) {
        $variant = ProductVariant::whereHas('product', fn ($q) => $q->where('store_id', $c['store']))->firstOrFail();
        $branch = Branch::findOrFail($c['branch']);
        $customer = User::create(['name' => 'Malika Karimova', 'phone' => $phone(), 'password' => bcrypt(Str::random(20))]);
        $address = ['address' => 'Amir Temur 1', 'latitude' => (float) $branch->latitude, 'longitude' => (float) $branch->longitude];
        if ($c['money'] === 'online') {
            $order = Order::create(['store_id' => $c['store'], 'branch_id' => $branch->id, 'user_id' => $customer->id, 'status' => OrderStatus::NEW,
                'order_type' => $c['type'], 'channel' => 'telegram', 'payment_method' => 'click', 'payment_owner' => 'STORE', 'payment_status' => 'paid',
                'subtotal' => 100000, 'total_price' => 100000, 'commission_amount' => 0, 'shipping_address' => $address, 'short_code' => Order::drawShortCode('ORD-')]);
            OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant->id, 'product_name' => 'Cheeseburger', 'variant_name' => 'Regular',
                'quantity' => 2, 'unit_price' => 50000, 'total_price' => 100000, 'stock_taken' => 0]);
            Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'merchant_scope' => Payment::merchantScopeOf($order), 'provider' => 'click',
                'provider_transaction_id' => (string) Str::uuid(), 'amount' => 100000, 'status' => 'paid', 'paid_at' => now(), 'payload' => []]);
            OrderStatusHistory::create(['order_id' => $order->id, 'status' => OrderStatus::NEW->value, 'notes' => 'created']);
            app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::ACCEPTED, null, []);

            return ['uuid' => $order->refresh()->uuid];
        }
        if ($c['money'] === 'keshbek') {
            DB::table('users')->where('id', $customer->id)->update(['balance' => 100000]);
        }
        $order = app(CreateOrderAction::class)->execute($customer->refresh(), [['variant_id' => $variant->uuid, 'quantity' => 2]],
            ['store_id' => $c['store'], 'type' => $c['type'], 'payment_method' => $c['money'], 'branch_id' => $branch->id] + ($c['type'] === 'delivery' ? $address : []));
        if ((int) $order->branch_id !== (int) $branch->id) {
            throw new LogicException("the order went to branch {$order->branch_id}");
        }

        return ['uuid' => $order->refresh()->uuid];
    },
    // The customer takes it back
    'cancelled' => function (array $c) use ($order) {
        $o = $order($c);
        app(OrderStatusService::class)->transition($o, OrderStatus::CANCELED, User::findOrFail($o->user_id), ['cancel_reason' => CancelReason::CUSTOMER_REQUEST]);

        return [];
    },
    // Every time of the alarm goes back: the same as waiting that long; then its next ring comes
    'pass' => function (array $c) use ($order) {
        $id = (int) DB::table('order_alerts')->where('order_id', $order($c)->id)->value('id');
        DB::table('order_alerts')->where('id', $id)->update(collect(['started_at', 'phone_ring_at', 'ring_until', 'next_ring_at'])
            ->mapWithKeys(fn (string $time) => [$time => DB::raw("{$time} - interval '" . (int) $c['seconds'] . " seconds'")])->all());
        app(OrderAlerts::class)->dispatch(new RingOrderAlert($id));

        return [];
    },
    // By hand, as the panel saves it
    'branch_status' => function (array $c) {
        Branch::findOrFail($c['branch'])->update(['status' => $c['status']]);

        return [];
    },
    // The stock keeper has none of what the dish is made of
    'stop_ingredient' => function (array $c) {
        $ingredient = Ingredient::create(['store_id' => $c['store'], 'name' => $c['name']]);
        $ingredient->products()->attach(Product::where('store_id', $c['store'])->firstOrFail()->id, ['is_critical' => true]);
        $entry = StopListEntry::create(['store_id' => $c['store'], 'branch_id' => $c['branch'], 'subject_type' => StopListSubject::INGREDIENT, 'subject_id' => $ingredient->id]);

        return ['id' => $entry->id];
    },
    // Both times of the pause go back, as if it had been set long ago; then the command of every minute comes
    'pass_pause' => function (array $c) use ($app) {
        BranchPause::query()->where('branch_id', $c['branch'])->whereNull('ended_at')->firstOrFail()->update(['started_at' => now()->subHours(3), 'until' => now()->subSecond()]);
        $app->make(Kernel::class)->call('branches:end-pauses');

        return [];
    },
    'books' => function (array $c) use ($order) {
        $o = $order($c);

        return [
            'accepted' => OrderStatusHistory::where('order_id', $o->id)->where('status', OrderStatus::ACCEPTED->value)->count(),
            'payment' => $o->payment_status->value,
            'balance' => (float) DB::table('users')->where('id', $o->user_id)->value('balance'),
        ];
    },
    // 15 minutes of the access token
    'expire_access' => fn (array $c) => ['tokens' => DB::table('personal_access_tokens')->where('tokenable_id', $c['person'])->update(['expires_at' => now()->subSecond()])],
    // The days in which a spent refresh token still counts as a lost answer (auth.tokens.refresh_repeat_days)
    'pass_refresh_repeat' => fn (array $c) => ['tokens' => DB::table('refresh_tokens')->where('user_id', $c['person'])->whereNotNull('used_at')->update(['used_at' => now()->subDays(6)])],
    // A minute of the one-code-a-minute limit and an hour of the five-an-hour one, by number and by address; and the minute
    // of the platform's own budget of SMS, which the scenarios together use up on a fast machine
    'pass_code_minute' => function (array $c) {
        foreach ([...(isset($c['person']) ? ['user:' . $c['person']] : []), 'phone:' . $c['phone'], ...array_map(ClientErrorLimits::ipKey(...), $c['addresses'])] as $who) {
            RateLimiter::clear(md5('otp-send' . 'cooldown:' . $who));
            RateLimiter::clear(md5('otp-send' . 'hourly:' . $who));
        }
        RateLimiter::clear('otp-global:minute');

        return [];
    },
];

echo json_encode(['ok' => true, 'data' => []]), "\n";
while (($line = fgets(STDIN)) !== false) {
    try {
        $command = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        Feature::flushCache();
        $answer = ['ok' => true, 'data' => $commands[$command['do']]($command)];
    } catch (Throwable $e) {
        $answer = ['ok' => false, 'error' => $e::class . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()];
    }
    echo json_encode($answer), "\n";
}
