<?php

/*
| The store's side of the server check (courier/tool/server-check.sh): what the staff, the customers and the clock do.
| One JSON command a line on stdin, one JSON answer a line on stdout, inside the real application (its models, services
| and settings), on the check's own database. Usage: php staff.php <backend directory>
*/

use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Staff\StaffDeliveries;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCouriers;
use App\Enums\BranchStatus;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\PosAppRelease;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Auth\DevicePairingService;
use App\Services\Auth\DeviceService;
use App\Services\Auth\StaffPinService;
use App\Services\Push\FcmClient;
use App\Services\Push\PushContent;
use App\Services\Push\PushOutcome;
use App\Services\Push\PushStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

$backend = $argv[1] ?? '';
require $backend . '/vendor/autoload.php';
if (getenv('COURIER_CHECK_TELEGRAM')) {
    // What this process sends goes where the server's messages go
    require dirname(__DIR__, 3) . '/tool/fake_telegram.php';
}
$app = require $backend . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::selectOne('select current_database() as name')->name;
if (!$app->environment('e2e') || preg_match('/e2e|testing/', $database) !== 1) {
    fwrite(STDERR, "refusing to work on APP_ENV={$app->environment()}, database {$database}\n");
    exit(1);
}

// The pushes of this process (the scheduler's commands run in it) as FCM would get them, and never sent
$pushes = new class extends FcmClient
{
    /** @var list<array<string, mixed>> */
    public array $sent = [];

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(PushContent $content, string $token): PushOutcome
    {
        $this->sent[] = $this->payload($content, $token)['message'];

        return new PushOutcome(PushStatus::SENT);
    }
};
$app->instance(FcmClient::class, $pushes);

$serial = (int) DB::table('users')->max('id');
$phone = function () use (&$serial): string {
    return '+99890' . str_pad((string) (7000000 + ++$serial), 7, '0', STR_PAD_LEFT);
};
$staff = function (Store $store, UserRole $role, Branch $branch, string $name) use ($phone): User {
    $number = $phone();

    return User::create([
        'name' => $name,
        'phone' => $number,
        'password' => bcrypt(Str::random(20)),
        'store_id' => $store->id,
        'branch_id' => $branch->id,
        'role' => $role->value,
        // Joined through their invite: a Telegram account of their own
        'telegram_id' => '7' . substr($number, -8),
    ]);
};
$manager = fn (User $courier): User => User::query()->where('store_id', $courier->store_id)->where('role', UserRole::MANAGER->value)->firstOrFail();
$delivery = fn (array $c): Delivery => Delivery::query()->where('uuid', $c['delivery'])->firstOrFail();

/** Every time of these rows goes $seconds back: the same as waiting that long. */
$age = function (string $table, string $column, int $id, array $times, int $seconds): void {
    DB::table($table)->where($column, $id)->update(collect($times)
        ->mapWithKeys(fn (string $time) => [$time => DB::raw("{$time} - interval '{$seconds} seconds'")])->all());
};

$commands = [
    // A store with a branch, a manager, one dish; the app on or off
    'store' => function (array $c) use ($staff) {
        $store = Store::forceCreate([
            'name' => $c['name'] ?? 'Server Check Burger', 'slug' => 'server-check-' . Str::lower(Str::random(8)), 'status' => 'active', 'is_open' => true,
            'open_time' => '00:00:00', 'close_time' => '00:00:00', 'commission_rate' => 10,
            'payment_settings' => ['cash' => ['enabled' => true], 'click' => ['enabled' => true], 'delivery_enabled' => true, 'pickup_enabled' => true, 'delivery_fee' => 0],
        ]);
        $branch = Branch::create(['store_id' => $store->id, 'name' => 'Main', 'address' => 'Chilonzor 9', 'phone' => '+998712000001',
            'latitude' => 41.311081, 'longitude' => 69.240562, 'radius_km' => 5, 'status' => BranchStatus::ACTIVE->value]);
        $manager = $staff($store, UserRole::MANAGER, $branch, 'Manager');
        $category = Category::create(['name' => 'Burgers', 'slug' => 'burgers-' . Str::lower(Str::random(8)), 'is_active' => true]);
        $product = Product::create(['store_id' => $store->id, 'category_id' => $category->id, 'name' => 'Cheeseburger', 'slug' => 'cheeseburger-' . Str::lower(Str::random(8)), 'status' => 'active']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => 'Regular', 'price' => 50000, 'stock' => 1000, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        // A kitchen display: only where "ready" is pressed at all can food be not ready yet
        Device::forceCreate(['uuid' => (string) Str::uuid(), 'type' => DeviceType::KDS->value, 'name' => 'Kitchen', 'store_id' => $store->id, 'branch_id' => $branch->id]);
        CourierSettings::forStore((int) $store->id)->fill($c['settings'] ?? [])->save();
        if ($c['app_on'] ?? true) {
            Feature::for($store)->activate(Features::COURIER_APP);
        }

        return ['id' => $store->id, 'branch' => $branch->id, 'variant' => $variant->refresh()->uuid, 'telegram_id' => (int) $manager->telegram_id, 'token' => $manager->createToken('server-check')->plainTextToken];
    },
    'app_on' => function (array $c) {
        $store = Store::findOrFail($c['store']);
        $c['on'] ? Feature::for($store)->activate(Features::COURIER_APP) : Feature::for($store)->deactivate(Features::COURIER_APP);

        return [];
    },
    'courier' => function (array $c) use ($staff) {
        $store = Store::findOrFail($c['store']);
        $courier = $staff($store, UserRole::COURIER, Branch::where('store_id', $store->id)->firstOrFail(), $c['name']);
        $courier->forceFill(['phone_verified_at' => now()])->save();

        return ['id' => $courier->id, 'phone' => $courier->phone, 'telegram_id' => (int) $courier->telegram_id];
    },
    // RIZQIM's own courier, who has no store; with the phone of a store's courier the same person has two accounts
    'fleet_courier' => function (array $c) use ($phone) {
        $courier = app(FleetCouriers::class)->register($c['name'], $c['phone'] ?? $phone(), '1');

        return ['id' => $courier->id, 'phone' => $courier->phone];
    },
    'fleet_approve' => function (array $c) {
        app(FleetCouriers::class)->approve(User::findOrFail($c['courier']), null);

        return [];
    },
    // The control centre blocks them
    'fleet_block' => function (array $c) {
        // An accepted order falls to its store as one the search had begun with
        DB::table('deliveries')->where('courier_id', $c['courier'])->where('state', 'accepted')->update(['current_provider' => 'rizqim']);
        app(FleetCouriers::class)->block(User::findOrFail($c['courier']), null, 'Server check');

        return [];
    },
    // They are late: the order falls to its store for good, as one the search had begun with
    'fleet_drop' => function (array $c) {
        $order = Order::where('uuid', $c['order'])->firstOrFail();
        DB::table('deliveries')->where('order_id', $order->id)->update(['current_provider' => 'rizqim']);

        return ['fell' => app(FleetAssignments::class)->drop($order, (int) $c['courier'])];
    },
    // The search has found this courier for an order paid online that RIZQIM brings
    'fleet_offer' => function (array $c) {
        $order = Order::where('uuid', $c['order'])->firstOrFail();
        $order->forceFill(['delivery_by' => FleetAssignments::BY_RIZQIM])->save();

        return ['said' => app(FleetAssignments::class)->offer($order->refresh(), User::findOrFail($c['courier']), (int) config('fleet.settings.offer_timeout_s'))->name];
    },
    // A cooked delivery order that nobody carries yet
    'order' => function (array $c) use ($phone) {
        $branch = Branch::where('store_id', $c['store'])->firstOrFail();
        $variant = ProductVariant::whereHas('product', fn ($q) => $q->where('store_id', $c['store']))->firstOrFail();
        $customer = User::create(['name' => 'Malika Karimova', 'phone' => $phone(), 'password' => bcrypt(Str::random(20))]);
        // Signed in with their phone: only somebody who can open the app is asked for a code
        $customer->forceFill(['phone_verified_at' => now()])->save();
        $cash = $c['cash'] ?? true;
        $order = Order::create(['store_id' => $c['store'], 'branch_id' => $branch->id, 'user_id' => $customer->id,
            'status' => ($c['ready'] ?? true) ? OrderStatus::READY : OrderStatus::PREPARING, 'order_type' => 'delivery',
            'payment_method' => $cash ? 'cash' : 'click', 'total_price' => 50000, 'delivery_price' => $c['fee'] ?? 0, 'commission_amount' => 5000,
            'shipping_address' => ['address' => 'Amir Temur 1', 'entrance' => '2', 'floor' => '3', 'apartment' => '14', 'latitude' => 41.311081, 'longitude' => 69.240562]]);
        if (!$cash || ($c['paid'] ?? false)) {
            $order->forceFill(['payment_status' => 'paid'])->save();
        }
        OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant->id, 'product_name' => 'Cheeseburger', 'variant_name' => 'Regular',
            'quantity' => 2, 'unit_price' => 25000, 'total_price' => 50000, 'stock_taken' => 2, 'kitchen_status' => ($c['ready'] ?? true) ? 'ready' : 'pending']);
        OrderStatusHistory::create(['order_id' => $order->id, 'status' => OrderStatus::NEW->value, 'notes' => 'created']);

        return ['uuid' => $order->refresh()->uuid];
    },
    'delivery_of' => fn (array $c) => ['uuid' => Delivery::query()->where('order_id', Order::where('uuid', $c['order'])->firstOrFail()->id)->firstOrFail()->uuid],
    // POST /dispatch/deliveries/{uuid}/reassign, also with the food on its way
    'reassign' => function (array $c) use ($delivery, $manager) {
        app(StaffDeliveries::class)->reassign($manager(User::query()->findOrFail($c['courier'])), $delivery($c)->uuid, (int) $c['courier'], null);

        return [];
    },
    // Telegram's launch of the Mini App by this account, signed with the bot's token
    'launch' => function (array $c) {
        $fields = ['auth_date' => (string) time(), 'query_id' => 'E2E' . Str::random(8),
            'user' => json_encode(['id' => $c['telegram_id'], 'first_name' => $c['name'], 'language_code' => 'uz'])];
        ksort($fields);
        $lines = implode("\n", array_map(fn (string $k) => "{$k}={$fields[$k]}", array_keys($fields)));
        $key = hash_hmac('sha256', (string) config('services.telegram.bot_token'), 'WebAppData', true);

        return ['init_data' => http_build_query($fields + ['hash' => hash_hmac('sha256', $lines, $key)]), 'bot' => config('services.telegram.bot_username')];
    },
    // What the customer sees on their phone
    'code' => fn (array $c) => ['code' => app(DeliveryConfirmation::class)->codeFor($delivery($c)->order)],
    'pass' => function (array $c) use ($delivery, $age) {
        $id = (int) $delivery($c)->id;
        $age('deliveries', 'id', $id, ['assigned_at', 'accepted_at', 'picked_up_at', 'arrived_at', 'failed_at', 'offer_expires_at', 'completed_at', 'ended_at'], (int) $c['seconds']);
        $age('courier_ops', 'delivery_id', $id, ['occurred_at', 'received_at'], (int) $c['seconds']);

        return [];
    },
    // 15 minutes of the access token
    'expire_access' => fn (array $c) => ['tokens' => DB::table('personal_access_tokens')->where('tokenable_id', $c['courier'])->update(['expires_at' => now()->subSecond()])],
    // How long ago the phone spent a refresh token (3 days: repeating it is no lost answer any more)
    'pass_since_refresh' => fn (array $c) => ['tokens' => DB::table('refresh_tokens')->where('user_id', $c['courier'])->whereNotNull('used_at')->update(['used_at' => DB::raw("used_at - interval '" . (int) $c['seconds'] . " seconds'")])],
    // What the control centre's block, unblock and closing of the sessions do
    'block' => function (array $c) use ($manager) {
        $courier = User::findOrFail($c['courier']);
        app(UserBlocking::class)->block($courier, $manager($courier), 'Server check');

        return [];
    },
    'unblock' => function (array $c) {
        app(UserBlocking::class)->unblock(User::findOrFail($c['courier']));

        return [];
    },
    'close_sessions' => fn (array $c) => app(UserBlocking::class)->closeSessions(User::findOrFail($c['courier'])),
    // What the store's list of devices does
    'revoke_device' => function (array $c) use ($manager) {
        $courier = User::findOrFail($c['courier']);
        app(DeviceService::class)->revoke(Device::where('uuid', $c['device'])->where('user_id', $courier->id)->firstOrFail(), $manager($courier));

        return [];
    },
    // A minute of the one-code-a-minute limit, and of the platform's own budget of SMS, which the scenarios together use up
    // on a fast machine
    'pass_code_minute' => function (array $c) {
        RateLimiter::clear(md5('otp-send' . 'cooldown:phone:' . $c['phone']));
        RateLimiter::clear('otp-global:minute');

        return [];
    },
    // The cash (e2e/courier). Another member of the staff, signed in to the panel
    'person' => function (array $c) use ($staff) {
        $store = Store::findOrFail($c['store']);
        $user = $staff($store, UserRole::from($c['role']), Branch::where('store_id', $store->id)->firstOrFail(), $c['name']);

        return ['id' => $user->id, 'token' => $user->createToken('server-check')->plainTextToken];
    },
    // The code a new till is paired with, and a cashier with a PIN
    'till' => function (array $c) use ($staff) {
        $store = Store::findOrFail($c['store']);
        $branch = Branch::where('store_id', $store->id)->firstOrFail();
        $cashier = $staff($store, UserRole::CASHIER, $branch, 'Kassir');
        app(StaffPinService::class)->setPin($cashier, '4831', null);
        $manager = User::query()->where('store_id', $store->id)->where('role', UserRole::MANAGER->value)->firstOrFail();

        return ['code' => app(DevicePairingService::class)->createCode($store, $branch, DeviceType::POS, 'Kassa', $manager)['code'], 'cashier' => $cashier->id, 'pin' => '4831'];
    },
    // Somebody of the RIZQIM team, signed in to the control centre a moment ago (no code is asked for again)
    'operator' => function () {
        $member = new User();
        $member->forceFill(['name' => 'Navbatchi', 'email' => Str::lower(Str::random(12)) . '@rizqim.test', 'password' => bcrypt(Str::random(20)), 'platform_role' => PlatformRole::SUPERADMIN,
            'app_authentication_secret' => Str::random(32), 'two_factor_confirmed_at' => now()])->save();

        $sessions = app(AdminSessionService::class);
        $session = $sessions->open($member, Request::create('/'));
        $sessions->markReauthenticated($session->accessToken);

        return ['token' => $session->plainTextToken];
    },
    // The store by the server's own books: what it owes RIZQIM and has there, the couriers' lines, the hand-overs with
    // the tills' movements of them (`unpaired`: one without the other, or of another sum), and who lost food
    'books' => function (array $c) {
        $store = (int) $c['store'];
        $rows = fn (string $table) => DB::table($table)->where('store_id', $store)->orderBy('id')->get(['type', 'amount'])->map(fn ($row) => [$row->type, (string) $row->amount])->all();
        $handovers = DB::table('courier_cash_handovers as h')->where('h.store_id', $store);

        return [
            'debt' => $rows('store_transactions'),
            'wallet' => $rows('store_wallet_transactions'),
            'lines' => CourierCashEntry::query()->where('store_id', $store)->orderBy('id')->get()->map(fn (CourierCashEntry $e) => [$e->courier_id, $e->type->value, (string) $e->amount])->all(),
            'accounts' => DB::table('courier_cash_accounts')->where('store_id', $store)->count(),
            'handovers' => (clone $handovers)->orderBy('h.id')->get(['h.direction', 'h.source', 'h.counted_amount'])->map(fn ($h) => [$h->direction, $h->source, (string) $h->counted_amount])->all(),
            'movements' => DB::table('cash_movements')->where('store_id', $store)->where('category', 'courier')->count(),
            'unpaired' => (clone $handovers)->leftJoin('cash_movements as m', 'm.id', '=', 'h.cash_movement_id')->where('h.source', 'till')
                ->whereRaw("(m.id IS NULL OR m.category IS DISTINCT FROM 'courier' OR m.shift_id <> h.shift_id OR m.amount <> h.counted_amount OR m.type <> CASE h.direction WHEN 'in' THEN 'cash_in' ELSE 'cash_out' END)")->count(),
            'shifts' => DB::table('pos_shifts')->where('store_id', $store)->count(),
            'lost' => DB::table('audit_logs')->where('store_id', $store)->where('action', 'courier_cash.goods_lost')->count(),
        ];
    },
    // K3 (e2e/courier): a command of the scheduler or of an operator, as the server's own process runs it
    'artisan' => function (array $c) {
        if (!str_starts_with($c['line'], 'courier:')) {
            throw new InvalidArgumentException('a courier: command');
        }

        return ['exit' => Artisan::call($c['line']), 'said' => trim(Artisan::output())];
    },
    // The pushes to a phone, by its push token, the oldest first
    'pushes' => fn (array $c) => ['pushes' => array_values(array_filter($pushes->sent, fn (array $message) => $message['token'] === $c['token']))],
    // Time goes by for what redis-geo knows of a courier; the sweep went on every minute of it, as the scheduler runs it
    'geo_pass' => function (array $c) {
        $geo = Redis::connection('geo');
        [$hb, $pos, $seconds] = ["courier:hb:{$c['courier']}", "courier:pos:{$c['courier']}", (int) $c['seconds']];
        foreach (['loc', 'seen', 'pushed', 'told'] as $time) {
            if ($geo->hexists($hb, $time)) {
                $geo->hincrby($hb, $time, -$seconds);
            }
        }
        if ($geo->exists($pos)) {
            $left = $geo->ttl($pos) - $seconds;
            $geo->hincrby($pos, 'at', -1000 * $seconds);
            $geo->hincrby($pos, 'm', -1000 * $seconds);
            $left > 0 ? $geo->expire($pos, $left) : $geo->del($pos);
        }
        $over = 'courier:over:' . CourierShift::query()->where('courier_id', $c['courier'])->max('id');
        if (($left = $geo->ttl($over)) > 0) {
            $left > $seconds ? $geo->expire($over, $left - $seconds) : $geo->del($over);
        }
        $geo->set('geo:swept', time() - 60);
        $geo->set('geo:since', ($geo->get('geo:since') ?: time()) - $seconds);

        return [];
    },
    // redis-geo is back: the servers ask it at once and not in 10 seconds (RedisGeo::DOWN)
    'geo_back' => function (array $c) {
        Redis::purge('geo');
        Cache::store('file')->forget('courier-geo-down');

        return [];
    },
    // Whether anything of the courier is kept
    'geo_has' => fn (array $c) => ['keys' => array_values(array_filter(["courier:hb:{$c['courier']}", "courier:pos:{$c['courier']}"], fn (string $key) => (bool) Redis::connection('geo')->exists($key)))],
    'shift_of' => function (array $c) {
        $shift = CourierShift::query()->where('courier_id', $c['courier'])->orderByDesc('id')->firstOrFail();

        return ['open' => $shift->isOpen(), 'end_reason' => $shift->end_reason?->value, 'needs_reassign' => $shift->needs_reassign];
    },
    'minimum' => function (array $c) {
        PosAppRelease::query()->where('app', 'courier')->delete();
        if (($c['version'] ?? null) !== null) {
            PosAppRelease::create(['app' => 'courier', 'platform' => 'android', 'version' => $c['version'], 'build' => 1, 'file_url' => 'https://rizqim.uz/releases/courier/rizqim-kuryer.apk',
                'sha256' => str_repeat('a', 64), 'size_bytes' => 1, 'released_at' => now(), 'is_minimum' => true]);
        }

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
        $answer = ['ok' => false, 'error' => $e::class . ': ' . $e->getMessage()];
    }
    echo json_encode($answer), "\n";
}
