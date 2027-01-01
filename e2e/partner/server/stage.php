<?php

/*
| Everything of a scenario that is neither the partner app nor the outside world (scripts/partner-e2e.sh): the store and
| its people, the customer, the till, the operator, and time. One JSON command a line on stdin, one JSON answer a line on
| stdout, inside the real application, on the stack's own database. What a person does on a screen goes over HTTP from
| the test; here is only what has no route or would take minutes. Usage: php stage.php <backend directory>
*/

use App\Domain\ClientErrors\ClientErrorLimits;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Enums\BranchStatus;
use App\Enums\DeviceType;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Device;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Admin\AdminSessionService;
use App\Services\Auth\DevicePairingService;
use App\Services\Auth\StaffPinService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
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

// Several test files run side by side, each with a stage of its own: no counter would be free of the others'
$phone = function (): string {
    do {
        $number = '+99890' . str_pad((string) random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
    } while (User::query()->where('phone', $number)->exists());

    return $number;
};
$order = fn (array $c): Order => Order::query()->where('uuid', $c['order'])->firstOrFail();
$alert = fn (array $c): ?OrderAlert => OrderAlert::query()->where('order_id', $order($c)->id)->first();

// The alarm's jobs in the queue: those that carry its number (a serialized object inside JSON)
$jobs = fn (int $id) => DB::table('jobs')->whereRaw('strpos(payload, ?) > 0', ['alertId\\";i:' . $id . ';']);
/** Until the real worker has done everything of the alarm that is due. */
$settle = function (int $id) use ($jobs): void {
    $end = microtime(true) + 30;
    while ($jobs($id)->where(fn ($q) => $q->whereNotNull('reserved_at')->orWhere('available_at', '<=', time()))->exists()) {
        if (microtime(true) > $end) {
            throw new RuntimeException("the worker did not finish the jobs of alert {$id} in 30 s");
        }
        usleep(20_000);
    }
};

$commands = [
    // The app is on; `telegram`: the store has a staff group; `click`: its own Click account
    'store' => function (array $c) use ($phone) {
        $click = ['enabled' => true, 'service_id' => '32104', 'merchant_id' => '777', 'secret_key' => 'e2e-' . Str::random(16)];
        $store = Store::forceCreate([
            'name' => $c['name'], 'slug' => 'partner-e2e-' . Str::lower(Str::random(10)), 'status' => 'active', 'is_open' => true,
            'open_time' => '00:00:00', 'close_time' => '00:00:00', 'commission_rate' => 10, 'payment_account_type' => 'own_account',
            'telegram_admin_chat_id' => ($c['telegram'] ?? false) ? '-100' . random_int(1000000, 9999999) : null,
            'payment_settings' => ['cash' => ['enabled' => true], 'click' => $click, 'delivery_enabled' => true, 'pickup_enabled' => true, 'delivery_fee' => 0],
        ]);
        $branches = [];
        for ($i = 0; $i < $c['branches']; $i++) {
            $branches[] = Branch::create(['store_id' => $store->id, 'name' => 'Filial ' . ($i + 1), 'address' => 'Chilonzor 9', 'phone' => '+998712000001',
                'latitude' => 41.311081 + $i * 0.2, 'longitude' => 69.240562, 'radius_km' => 5, 'status' => BranchStatus::ACTIVE->value])->id;
        }
        $category = Category::create(['name' => 'Burgers', 'slug' => 'burgers-' . Str::lower(Str::random(10)), 'is_active' => true]);
        $product = Product::create(['store_id' => $store->id, 'category_id' => $category->id, 'name' => 'Cheeseburger', 'slug' => 'cheeseburger-' . Str::lower(Str::random(10)), 'status' => 'active']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => 'Regular', 'price' => 50000, 'stock' => 1000, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        Feature::for($store)->activate(Features::PARTNER_APP);
        $customer = User::create(['name' => 'Malika Karimova', 'phone' => $phone(), 'password' => bcrypt(Str::random(20))]);

        return ['id' => $store->id, 'uuid' => $store->refresh()->uuid, 'branches' => $branches, 'product' => $product->id, 'variant' => $variant->uuid, 'customer' => $customer->createToken('mobile-api')->plainTextToken];
    },
    // The couriers have the courier app, and at most this much of the store's cash
    'couriers_on' => function (array $c) {
        $store = Store::findOrFail($c['store']);
        CourierSettings::forStore((int) $store->id)->fill(['cash_limit' => $c['limit']])->save();
        Feature::for($store)->activate(Features::COURIER_APP);

        return [];
    },
    // Stock-ins from photos, and what the market list of FakeStockReader has, but for the greens, the tomatoes and the salt
    'photos_on' => function (array $c) {
        Feature::for(Store::findOrFail($c['store']))->activate(Features::STOCK_PHOTO);
        foreach (["Go'sht (mol, suyaksiz)" => '95000', 'Sabzi' => '5000'] as $name => $price) {
            $ingredient = Ingredient::create(['store_id' => $c['store'], 'name' => $name]);
            $ingredient->forceFill(['base_unit' => 'kg'])->save();
            app(IngredientPrices::class)->set($ingredient, $price);
        }

        return [];
    },
    // Joined through their invite, with a number they proved by an SMS
    'person' => function (array $c) use ($phone) {
        $user = User::create([
            'name' => $c['name'], 'phone' => $phone(), 'password' => bcrypt(Str::random(20)), 'store_id' => $c['store'], 'branch_id' => $c['branch'] ?? null,
            'role' => UserRole::from($c['role'])->value, 'telegram_id' => '7' . str_pad((string) random_int(1, 999999999), 9, '0', STR_PAD_LEFT),
        ]);
        $user->forceFill(['phone_verified_at' => now()])->save();

        return ['id' => $user->id, 'phone' => $user->phone];
    },
    // A number that is nobody's in RIZQIM
    'number' => fn () => ['phone' => $phone()],
    // Staff in the Mini App: a sign-in without a device
    'miniapp' => fn (array $c) => ['token' => User::findOrFail($c['person'])->createToken('mobile-api')->plainTextToken],
    // A till that is on, and a cashier with a PIN
    'till' => function (array $c) {
        $owner = User::query()->where('store_id', $c['store'])->where('role', UserRole::OWNER->value)->firstOrFail();
        $pairing = app(DevicePairingService::class);
        $terminal = $pairing->pair($pairing->createCode($owner->store, Branch::findOrFail($c['branch']), DeviceType::POS, 'Kassa', $owner)['code'], ['platform' => 'android']);
        Device::query()->whereKey($terminal['device']->id)->update(['last_seen_at' => now()]);
        $cashier = User::findOrFail($c['cashier']);
        app(StaffPinService::class)->setPin($cashier, '4831', null);

        return ['uuid' => $terminal['device']->uuid, 'token' => $terminal['token'], 'pin' => '4831'];
    },
    // A button under the order's card in the staff group, pressed by the person: what Telegram sends to the webhook
    'telegram' => function (array $c) use ($order) {
        $token = Str::random(32);
        TelegramAction::create(['order_id' => $order($c)->id, 'action' => 'accept', 'token' => $token, 'expires_at' => now()->addHour()]);
        $id = (int) User::findOrFail($c['person'])->telegram_id;

        return ['secret' => (string) config('services.telegram.webhook_secret'), 'update' => ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb', 'from' => ['id' => $id, 'first_name' => 'Staff'], 'message' => ['message_id' => 7, 'chat' => ['id' => $id]], 'data' => $token,
        ]]];
    },
    // The two requests of Click for the order, signed with the store's own key: Prepare and Complete
    'click' => function (array $c) use ($order) {
        $o = $order($c);
        $key = $o->store->payment_settings['click']['secret_key'];
        $trans = (string) random_int(100000, 999999999);
        $make = function (int $action) use ($o, $key, $trans) {
            $form = ['click_trans_id' => $trans, 'service_id' => '32104', 'click_paydoc_id' => '1', 'merchant_trans_id' => $o->uuid, 'amount' => (string) $o->total_price,
                'action' => (string) $action, 'error' => '0', 'error_note' => 'Success', 'sign_time' => now()->format('Y-m-d H:i:s')] + ($action === 1 ? ['merchant_prepare_id' => (string) $o->id] : []);
            $form['sign_string'] = md5($trans . '32104' . $key . $o->uuid . ($action === 1 ? $o->id : '') . $form['amount'] . $action . $form['sign_time']);

            return $form;
        };

        return ['prepare' => $make(0), 'complete' => $make(1)];
    },
    // Somebody of the RIZQIM team, signed in to the control centre
    'operator' => function () {
        $member = new User();
        $member->forceFill(['name' => 'Navbatchi', 'email' => Str::lower(Str::random(12)) . '@rizqim.test', 'password' => bcrypt(Str::random(20)), 'platform_role' => PlatformRole::SUPERADMIN,
            'app_authentication_secret' => Str::random(32), 'two_factor_confirmed_at' => now()])->save();

        return ['token' => app(AdminSessionService::class)->open($member, Request::create('/'))->plainTextToken];
    },
    // Everything of the order's alarm goes $seconds back, its waiting jobs too: the same as waiting that long. The real
    // worker finds what is due by then; the answer comes when it is done
    'pass' => function (array $c) use ($alert, $jobs, $settle) {
        $id = (int) ($alert($c)->id ?? throw new LogicException('the order has no alert'));
        $settle($id);
        $seconds = (int) $c['seconds'];
        DB::transaction(function () use ($id, $seconds, $jobs) {
            DB::table('order_alerts')->where('id', $id)->update(collect(['started_at', 'phone_ring_at', 'ring_until', 'next_ring_at'])
                ->mapWithKeys(fn (string $time) => [$time => DB::raw("{$time} - interval '{$seconds} seconds'")])->all());
            $jobs($id)->update(['available_at' => DB::raw("available_at - {$seconds}")]);
        });
        $settle($id);

        return [];
    },
    // The order as if it had been placed so many days before, and handed over as long after as it was (HandOver)
    'days_ago' => function (array $c) use ($order) {
        $id = $order($c)->id;
        $back = fn (string $time) => DB::raw("{$time} - interval '" . (int) $c['days'] . " days'");
        DB::table('order_items')->where('order_id', $id)->update(['created_at' => $back('created_at')]);
        DB::table('orders')->where('id', $id)->update(['created_at' => $back('created_at'), 'pickup_handed_at' => $back('pickup_handed_at')]);

        return [];
    },
    // The branch's open pause goes $seconds back: the same as waiting that long. Nothing opens the branch by itself
    'pause_passes' => function (array $c) {
        $pause = BranchPause::query()->open()->where('branch_id', $c['branch'])->firstOrFail();
        $pause->update(['started_at' => $pause->started_at->subSeconds($c['seconds']), 'until' => $pause->until->subSeconds($c['seconds'])]);

        return [];
    },
    // The minute's run of the command, as the scheduler has it (routes/console.php)
    'scheduler' => function (array $c) {
        $exit = Artisan::call('schedule:test', ['--name' => $c['command'], '--no-interaction' => true]);
        if ($exit !== 0 || !str_contains($said = Artisan::output(), 'DONE')) {
            throw new RuntimeException("schedule:test --name={$c['command']}: " . ($said ?? $exit));
        }

        return [];
    },
    'settle' => function (array $c) use ($alert, $settle) {
        $a = $alert($c);
        $a === null ?: $settle((int) $a->id);

        return [];
    },
    // The alarm and the order by the server's own books
    'books' => function (array $c) use ($order, $alert) {
        $o = $order($c);
        $a = $alert($c);

        return [
            'order' => $o->status->value,
            'payment' => $o->payment_status->value,
            'accepted' => OrderStatusHistory::query()->where('order_id', $o->id)->where('status', 'accepted')->count(),
            'alert' => $a === null ? null : [
                'id' => $a->id, 'kind' => $a->kind->value, 'state' => $a->state->value, 'tier' => $a->tier, 'rings' => $a->rings_sent, 'ack_via' => $a->ack_via?->value,
                'ack_reason' => $a->ack_reason?->value, 'acked_by' => $a->acked_by, 'phones_after' => (int) $a->started_at->diffInSeconds($a->phone_ring_at),
                'deliveries' => OrderAlertDelivery::query()->where('alert_id', $a->id)->orderBy('id')->get()
                    ->map(fn (OrderAlertDelivery $d) => ['channel' => $d->channel->value, 'tier' => $d->tier, 'seq' => $d->seq, 'user' => $d->user_id, 'extra' => $d->extra_phone_no, 'status' => $d->provider_status?->value])->all(),
            ],
        ];
    },
    // The limits of the codes in SMS: of a sign-in by number and by address, of a person in the app
    'forget_codes' => function (array $c) {
        foreach (isset($c['person']) ? ['user:' . $c['person']] : ['phone:' . $c['phone'], ClientErrorLimits::ipKey($c['address'])] as $who) {
            RateLimiter::clear(md5('otp-send' . 'cooldown:' . $who));
            RateLimiter::clear(md5('otp-send' . 'hourly:' . $who));
        }

        return [];
    },
];

echo json_encode(['ok' => true, 'data' => new stdClass()]), "\n";
while (($line = fgets(STDIN)) !== false) {
    try {
        $command = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        Feature::flushCache();
        $answer = ['ok' => true, 'data' => (object) $commands[$command['do']]($command)];
    } catch (Throwable $e) {
        $answer = ['ok' => false, 'error' => $e::class . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()];
    }
    echo json_encode($answer), "\n";
}
