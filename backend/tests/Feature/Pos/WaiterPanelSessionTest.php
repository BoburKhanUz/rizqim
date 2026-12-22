<?php

namespace Tests\Feature\Pos;

use App\Services\Sms\SmsServiceInterface;
use App\Enums\UserRole;
use App\Models\Hall;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\PosHallFixtures;
use Tests\TestCase;

/**
 * Wave U-2 (a waiter in the browser): the role boundary of a branch-bound waiter who signed in on the partner web
 * with their login phone and an SMS code. There is no terminal and no staff PIN session behind the token.
 *
 * Allowed: the branch's POS bootstrap, menu, floor and open orders; opening an order, rounds, sending to the kitchen,
 * "served", removing an unsent line, the guests count, asking for the bill, reading the bills; the branch's live
 * channel. Refused: every payment, closing, refunds, shifts and the cash drawer, a discount, a void after sending, a
 * waiver or a cancel without a manager, another waiter's order, another branch, another store, the owner's settings.
 */
class WaiterPanelSessionTest extends TestCase
{
    use PosHallFixtures;
    use RefreshDatabase;

    private const PHONE = '+998901112233';

    /** @var list<string> the SMS codes sent so far */
    private array $codes = [];

    /** The waiter's partner web access token */
    private string $token;

    private ModifierGroup $sauces;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $message) {
            preg_match('/\d{6}/', $message, $match);
            $this->codes[] = $match[0];

            return true;
        });

        $this->setUpPosHall();
        $this->sauces = $this->makeGroup('Sous', ['Achchiq' => 0, 'Pishloq' => 3000], ['min_select' => 0, 'max_select' => 2], [], $this->shashlik->product);
        $this->token = $this->panelSignIn($this->waiter);
    }

    /**
     * Signs $user in as the partner web does: login phone, SMS code, a `web` device. Returns the access token.
     */
    private function panelSignIn(User $user, string $phone = self::PHONE): string
    {
        app(StaffPhoneLoginService::class)->vouch($user, $phone);
        // Past the one-code-a-minute cooldown of otp-send
        $this->travel(61)->seconds();
        $this->withBearer(null)->postJson('/api/v1/auth/phone/send-code', ['phone' => $phone])->assertOk();

        $data = $this->withBearer(null)->postJson('/api/v1/auth/phone/verify', [
            'phone' => $phone,
            'code' => end($this->codes),
            'account' => 'staff',
            'device' => ['type' => 'web', 'name' => 'Hamkor veb-panel', 'platform' => 'web'],
        ])->assertOk()->json('data');

        $token = (string) $data['token'];
        // The session is this person's, in their store and branch
        $this->bearerJson('GET', '/api/v1/me/permissions', $token)->assertOk()
            ->assertJsonPath('data.role', $user->role->value)
            ->assertJsonPath('data.store_id', $user->store_id)
            ->assertJsonPath('data.branch_id', $user->branch_id);

        return $token;
    }

    /**
     * @return array<string, mixed> the order as the API answers it
     */
    private function openAsWaiter(int $guests = 2, array $extra = []): array
    {
        return $this->openPos($this->token, $this->table, $guests, $extra)->assertCreated()->json('data');
    }

    public function test_the_panel_token_reads_the_bootstrap_the_menu_the_floor_and_the_open_orders_of_its_branch(): void
    {
        $mine = $this->openAsWaiter(2, ['items' => [$this->line($this->tea, 1)]]);
        $cashiers = $this->openedOrder($this->openPos($this->cashier, $this->room, 4));
        $elsewhere = $this->openedOrder($this->pos($this->owner, 'POST', '/pos/orders', ['branch_id' => $this->otherBranch->id, 'channel' => 'pos_hall', 'guests_count' => 2]));

        // The bootstrap: the waiter's own branch, no terminal, the waiter's rights only
        $bootstrap = $this->pos($this->token, 'GET', '/pos/bootstrap')->assertOk()->json('data');
        $this->assertSame($this->branch->id, $bootstrap['branch']['id']);
        $this->assertNull($bootstrap['device']);
        $this->assertNull($bootstrap['shift']);
        $this->assertNull($bootstrap['lan']);
        $this->assertSame($this->waiter->id, $bootstrap['user']['id']);
        $this->assertSame('waiter', $bootstrap['user']['role']);
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.manage', 'tables.manage', 'menu.view'], $bootstrap['user']['permissions']);

        // The menu with its modifier groups and what is unavailable now
        $catalog = $this->pos($this->token, 'GET', '/pos/catalog')->assertOk()->json('data');
        $this->assertSame('pos_hall', $catalog['channel']);
        $this->assertSame($this->branch->id, $catalog['branch']['id']);
        $shashlik = collect($catalog['products'])->firstWhere('id', $this->shashlik->product_id);
        $this->assertSame($this->shashlik->uuid, $shashlik['variants'][0]['uuid']);
        $this->assertSame(['Achchiq', 'Pishloq'], array_column($shashlik['modifier_groups'][0]['modifiers'], 'name'));
        $this->assertSame(2, $shashlik['modifier_groups'][0]['max_select']);
        // The kazan plov has no open batch: shown, not sellable
        $this->assertSame('sold_out', collect($catalog['products'])->firstWhere('id', $this->plov->product_id)['unavailable_reason']);

        // The floor and the open orders: this branch only
        $floor = $this->pos($this->token, 'GET', '/pos/floor')->assertOk()->json('data');
        $this->assertSame($this->branch->id, $floor['branch_id']);
        $places = collect($floor['halls'])->flatMap(fn ($hall) => $hall['tables'])->keyBy('name');
        $this->assertSame($mine['uuid'], $places['Stol 5']['orders'][0]['uuid']);
        $this->assertSame('occupied', $places['1-xona']['status']);
        $this->assertSame('free', $places['Tapchan 1']['status']);

        $open = $this->pos($this->token, 'GET', '/pos/orders')->assertOk()->json('data');
        $rows = collect($open['orders'] ?? $open)->keyBy('uuid');
        $this->assertTrue($rows->has($mine['uuid']));
        $this->assertTrue($rows->has($cashiers->uuid));
        $this->assertFalse($rows->has($elsewhere->uuid));
        $this->assertSame($this->waiter->id, $rows[$mine['uuid']]['waiter']['id']);

        // One order, and its bills (the bill view): reading only
        $this->pos($this->token, 'GET', "/pos/orders/{$mine['uuid']}")->assertOk()
            ->assertJsonPath('data.waiter.id', $this->waiter->id)
            ->assertJsonPath('data.items.0.product_name', 'Choy');
        $this->pos($this->token, 'GET', "/pos/orders/{$cashiers->uuid}")->assertOk();
        $this->pos($this->token, 'GET', "/pos/orders/{$mine['uuid']}/bills")->assertOk()->assertJsonPath('data.bills', []);

    }

    public function test_the_branchs_live_channel_is_signed_for_the_panel_token_and_no_other(): void
    {
        // A real signing broadcaster (no network); the channels were registered on the "null" one at boot
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');

        $foreignStore = $this->makeStore('Begona');
        $foreignBranch = $this->makeBranch($foreignStore, 'Begona filial');
        $join = fn (string $channel) => $this->withBearer($this->token)->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-{$channel}"]);

        $join("pos-branch.{$this->branch->id}")->assertOk()->assertJsonStructure(['auth']);
        $join("pos-branch.{$this->otherBranch->id}")->assertForbidden();
        $join("pos-branch.{$foreignBranch->id}")->assertForbidden();
        // The manager's and the owner's channels are not a waiter's
        $join("branch.{$this->branch->id}")->assertForbidden();
        $join("store.{$this->store->id}")->assertForbidden();
    }

    public function test_the_panel_token_takes_an_order_from_opening_to_asking_for_the_bill(): void
    {
        $order = $this->openAsWaiter(3);
        $uuid = $order['uuid'];
        $this->assertSame(1, $order['version']);
        $this->assertSame($this->waiter->id, $order['waiter']['id']);
        // No terminal behind a panel sign-in
        $this->assertNull($order['device_id']);
        $this->assertNull(Order::where('uuid', $uuid)->value('device_id'));

        // A round with a modifier and a note, held; the same Idempotency-Key replays the first answer
        $round = ['version' => 1, 'fire_mode' => 'hold', 'items' => [
            $this->line($this->shashlik, 2, ['modifiers' => [['id' => $this->modifier($this->sauces, 'Pishloq')->uuid, 'quantity' => 1]], 'note' => 'Piyozsiz']),
            $this->line($this->tea, 1),
            $this->line($this->bread, 1),
        ]];
        $added = $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/rounds", $round, 'round-1')->assertOk()->json('data');
        $this->assertSame(2, $added['version']);
        $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/rounds", $round, 'round-1')->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.version', 2);
        $this->assertSame(3, OrderItem::where('order_id', Order::where('uuid', $uuid)->value('id'))->count());

        $lines = collect($added['items'])->keyBy('product_name');
        $this->assertSame('Piyozsiz', $lines['Shashlik']['note']);
        $this->assertSame('Pishloq', $lines['Shashlik']['modifiers'][0]['name']);
        // 2 x (18 000 + 3 000) + 5 000 + 4 000: the server's own totals
        $this->assertSame('51000.00', $added['subtotal']);
        $this->assertSame(['pending'], collect($added['items'])->pluck('kitchen_status')->unique()->values()->all());

        // An unsent line is taken off without a manager
        $removed = $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/items/{$lines['Non']['id']}/void", ['version' => 2])->assertOk()->json('data');
        $this->assertSame(3, $removed['version']);
        $this->assertSame('47000.00', $removed['subtotal']);

        // To the kitchen: a held line goes when it is named
        $held = ['version' => 3, 'item_ids' => [$lines['Shashlik']['id'], $lines['Choy']['id']]];
        $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/send", ['version' => 3])->assertStatus(422)->assertJsonPath('data.reason', 'nothing_to_send');
        $sent = $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/send", $held, 'send-1')->assertOk()->json('data');
        $this->assertSame(4, $sent['version']);
        $this->assertSame('preparing', $sent['status']);
        $this->assertSame(['sent', 'sent', 'void'], collect($sent['items'])->pluck('kitchen_status')->sort()->values()->all());
        $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/send", $held, 'send-1')->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        // Served, the guests count, the bill request
        $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/items/{$lines['Choy']['id']}/served", ['version' => 4])->assertOk()->assertJsonPath('data.version', 5);
        $this->assertSame('served', OrderItem::find($lines['Choy']['id'])->kitchen_status->value);
        $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/guests", ['version' => 5, 'guests_count' => 4])->assertOk()->assertJsonPath('data.guests_count', 4);

        $asked = $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/request-bill", ['version' => 6])->assertOk()->json('data');
        $this->assertNotNull($asked['bill_requested_at']);
        $this->assertNotNull(Order::where('uuid', $uuid)->value('bill_requested_at'));

        // A stale version changes nothing
        $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/rounds", ['version' => 1, 'items' => [$this->line($this->tea, 1)]])
            ->assertStatus(409)->assertJsonPath('data.reason', 'version_conflict');
        // A POS change without an Idempotency-Key is refused
        $this->withBearer($this->token)->postJson("/api/v1/pos/orders/{$uuid}/send", ['version' => (int) $asked['version']])->assertStatus(428);
    }

    public function test_the_panel_token_takes_no_payment_closes_nothing_and_refunds_nothing(): void
    {
        $order = $this->openAsWaiter(2, ['send' => true, 'items' => [$this->line($this->tea, 2)]]);
        $uuid = $order['uuid'];
        // The cashier makes the bill; the waiter reads it
        $bill = (string) $this->pos($this->cashier, 'POST', "/pos/orders/{$uuid}/bills", ['version' => (int) $order['version'], 'mode' => 'single'])
            ->assertCreated()->json('data.bills.0.uuid');
        $this->pos($this->token, 'GET', "/pos/orders/{$uuid}/bills")->assertOk()->assertJsonPath('data.bills.0.uuid', $bill);

        $unknown = (string) Str::uuid();
        $refused = [
            ['POST', "/pos/bills/{$bill}/payments", ['tenders' => [['tender' => 'cash', 'amount' => '10000']]]],
            ['POST', "/pos/bills/{$bill}/fiscal-retry", []],
            ['GET', "/pos/fiscal-receipts/{$unknown}", []],
            ['POST', "/pos/orders/{$uuid}/close", []],
            ['POST', '/pos/refunds', ['payment_uuid' => $unknown, 'amount' => '10000', 'reason' => 'Choy sovuq edi']],
            ['POST', '/pos/shifts', ['opening_cash' => '0']],
            ['GET', '/pos/shifts/current', []],
            ['GET', '/pos/shifts', []],
            ['GET', "/pos/shifts/{$unknown}/x-report", []],
            ['POST', "/pos/shifts/{$unknown}/cash-movements", ['type' => 'out', 'amount' => '10000', 'reason' => 'Bozor']],
            ['POST', "/pos/shifts/{$unknown}/close", ['counted_cash' => '0']],
            // The other tills' money: nasiya, booking deposits, gift certificates
            ['GET', '/pos/customer-accounts', []],
            ['POST', "/pos/customer-accounts/{$unknown}/repayments", ['amount' => '10000', 'tender' => 'cash']],
            ['POST', "/pos/bookings/{$unknown}/deposits", ['amount' => '10000', 'tender' => 'cash']],
            ['POST', '/pos/vouchers/sell', ['amount' => '100000', 'tender' => 'cash']],
        ];
        foreach ($refused as [$method, $uri, $data]) {
            $status = $this->pos($this->token, $method, $uri, $data)->status();
            $this->assertSame(403, $status, "{$method} {$uri} answered {$status} to a waiter's panel token.");
        }

        $this->assertSame(0, Payment::count());
        $this->assertSame(0, PosShift::count());
        $this->assertSame('open', OrderBill::where('uuid', $bill)->firstOrFail()->status->value);
        $this->assertNull(Order::where('uuid', $uuid)->value('closed_at'));
    }

    public function test_a_discount_a_void_after_sending_a_waiver_and_a_cancel_need_a_manager(): void
    {
        $this->serviceFee('10');
        $order = $this->openAsWaiter(2, ['send' => true, 'items' => [$this->line($this->tea, 2)]]);
        $uuid = $order['uuid'];
        $version = (int) $order['version'];
        $item = (int) $order['items'][0]['id'];
        $before = Order::where('uuid', $uuid)->firstOrFail();

        // Even the cashier's small discount is not the waiter's: a waiter holds no pos.take_payment
        $this->branch->forceFill(['pos_settings' => ['cashier_discount_max_percent' => '10.00'] + (array) $this->branch->pos_settings])->save();

        $needsManager = [
            'orders.discount' => ["/pos/orders/{$uuid}/discount", ['version' => $version, 'kind' => 'percent', 'value' => '5', 'reason' => 'Doimiy mijoz']],
            'orders.void_item' => ["/pos/orders/{$uuid}/items/{$item}/void", ['version' => $version, 'reason' => 'Mehmon bekor qildi']],
            'orders.cancel' => ["/pos/orders/{$uuid}/cancel", ['version' => $version, 'reason' => 'Mehmon ketdi']],
        ];
        foreach ($needsManager as $permission => [$uri, $data]) {
            $this->pos($this->token, 'POST', $uri, $data)->assertForbidden()
                ->assertJsonPath('data.reason', 'approval_required')->assertJsonPath('data.permission', $permission);
            // A made-up approval is no approval
            $this->pos($this->token, 'POST', $uri, $data + ['approval_token' => 'not-an-approval'])->assertForbidden();
        }
        $this->pos($this->token, 'POST', "/pos/orders/{$uuid}/charges/service_charge/waive", ['version' => $version, 'reason' => 'Xizmat yomon'])
            ->assertForbidden()->assertJsonPath('data.reason', 'approval_required');

        $after = Order::where('uuid', $uuid)->firstOrFail();
        $this->assertSame($version, (int) $after->version);
        $this->assertSame((string) $before->total_price, (string) $after->total_price);
        $this->assertSame('0.00', (string) $after->discount);
        $this->assertNull($after->getAttribute('discount_kind'));
        $this->assertSame('sent', OrderItem::findOrFail($item)->kitchen_status->value);
        $this->assertNotSame('cancelled', $after->status->value);

        // The same small discount is the cashier's to give: the limit was really on
        $this->pos($this->cashier, 'POST', "/pos/orders/{$uuid}/discount", ['version' => $version, 'kind' => 'percent', 'value' => '5', 'reason' => 'Doimiy mijoz'])
            ->assertOk()->assertJsonPath('data.discount', '500.00');
    }

    public function test_another_waiters_order_is_read_only(): void
    {
        $colleague = $this->makeStaff(UserRole::WAITER, $this->branch);
        $theirs = $this->openedOrder($this->openPos($colleague, $this->room, 2, ['send' => true, 'items' => [$this->line($this->tea, 1)]]));
        $version = (int) $theirs->version;
        $item = (int) OrderItem::where('order_id', $theirs->id)->value('id');

        $this->pos($this->token, 'GET', "/pos/orders/{$theirs->uuid}")->assertOk()->assertJsonPath('data.waiter.id', $colleague->id);

        $changes = [
            ["/pos/orders/{$theirs->uuid}/rounds", ['version' => $version, 'items' => [$this->line($this->tea, 1)]]],
            ["/pos/orders/{$theirs->uuid}/send", ['version' => $version]],
            ["/pos/orders/{$theirs->uuid}/items/{$item}/served", ['version' => $version]],
            ["/pos/orders/{$theirs->uuid}/guests", ['version' => $version, 'guests_count' => 5]],
            ["/pos/orders/{$theirs->uuid}/request-bill", ['version' => $version]],
        ];
        foreach ($changes as [$uri, $data]) {
            $this->pos($this->token, 'POST', $uri, $data)->assertForbidden()
                ->assertJsonPath('data.reason', 'approval_required')
                ->assertJsonPath('data.permission', 'orders.manage')
                ->assertJsonPath('data.waiter_id', $colleague->id);
        }

        $theirs->refresh();
        $this->assertSame($version, (int) $theirs->version);
        $this->assertSame($colleague->id, (int) $theirs->waiter_id);
        $this->assertSame(1, OrderItem::where('order_id', $theirs->id)->count());
        $this->assertNull($theirs->bill_requested_at);
    }

    /**
     * Review U-B1: a POS order ends only at the till (POST /pos/orders/{uuid}/close with its bills paid, or
     * /pos/orders/{uuid}/cancel with a manager). The staff status endpoint, which the orders board and the kitchen
     * display use for online orders, must not end one: the order would leave the open orders unpaid and free its table.
     */
    public function test_the_staff_status_endpoint_never_ends_a_pos_order(): void
    {
        $mine = $this->openAsWaiter(2, ['send' => true, 'items' => [$this->line($this->tea, 2)]]);
        $colleague = $this->makeStaff(UserRole::WAITER, $this->branch);
        $theirs = $this->openedOrder($this->openPos($colleague, $this->room, 2, ['send' => true, 'items' => [$this->line($this->tea, 1)]]));
        $takeaway = $this->openedOrder($this->pos($this->cashier, 'POST', '/pos/orders', ['channel' => 'pos_takeaway', 'send' => true, 'items' => [$this->line($this->tea, 1)]]));
        $reason = \App\Enums\CancelReason::staffValues()[0];

        // The waiter's panel token, the same waiter and a manager on a till (a PIN session), the owner
        $manager = $this->makeStaff(UserRole::MANAGER, $this->branch);
        // A till each: a new PIN session on a terminal ends the one before it
        $actors = [
            'waiter PIN session' => $this->pinSession($this->pairTerminal($this->owner, $this->branch), $this->waiter),
            'manager PIN session' => $this->pinSession($this->pairTerminal($this->owner, $this->branch), $manager, '7352'),
            'panel token' => $this->token,
            'owner' => $this->owner,
        ];
        $ends = [['status' => 'delivered'], ['status' => 'canceled', 'reason' => $reason], ['status' => 'rejected', 'reason' => $reason]];

        foreach ($actors as $who => $actor) {
            foreach ([$mine['uuid'], $theirs->uuid, $takeaway->uuid] as $uuid) {
                foreach ($ends as $body) {
                    $response = $this->pos($actor, 'POST', "/staff/orders/{$uuid}/status", $body);
                    $this->assertSame(422, $response->status(), "{$who}: {$body['status']} answered {$response->status()} for a POS order.");
                    $response->assertJsonPath('data.reason', 'pos_order');
                }
            }
        }

        foreach ([$mine['uuid'], $theirs->uuid, $takeaway->uuid] as $uuid) {
            $order = Order::where('uuid', $uuid)->firstOrFail();
            $this->assertSame('preparing', $order->status->value);
            $this->assertNull($order->closed_at);
            $this->assertNull($order->canceled_at);
            $this->assertSame('pending', $order->payment_status->value);
        }
        $this->assertSame(0, Payment::count());

        // Still open at the till, the table still taken, and the cashier bills, takes the money and closes as before
        $open = $this->pos($this->cashier, 'GET', '/pos/orders')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$mine['uuid'], $theirs->uuid, $takeaway->uuid], collect($open['orders'] ?? $open)->pluck('uuid')->all());
        $floor = $this->pos($this->token, 'GET', '/pos/floor')->assertOk()->json('data');
        $this->assertSame('occupied', collect($floor['halls'])->flatMap(fn ($hall) => $hall['tables'])->keyBy('name')['Stol 5']['status']);
        $this->pos($this->cashier, 'POST', "/pos/orders/{$mine['uuid']}/bills", ['version' => (int) $mine['version'], 'mode' => 'single'])->assertCreated();

        // The kitchen's own moves of a POS order stay (the display marks a whole ticket ready)
        $this->pos($this->owner, 'POST', "/staff/orders/{$theirs->uuid}/status", ['status' => 'ready'])->assertOk()->assertJsonPath('data.status', 'ready');
        $this->assertNull(Order::where('uuid', $theirs->uuid)->value('closed_at'));

        // An online order is handed over and cancelled through the same endpoint as before
        $pickup = $this->orderWithItems(\App\Enums\OrderStatus::READY);
        $this->pos($this->token, 'POST', "/staff/orders/{$pickup->uuid}/status", ['status' => 'delivered'])->assertOk()->assertJsonPath('data.status', 'delivered');
        $online = $this->orderWithItems(\App\Enums\OrderStatus::ACCEPTED);
        $this->pos($this->owner, 'POST', "/staff/orders/{$online->uuid}/status", ['status' => 'canceled', 'reason' => $reason])->assertOk()->assertJsonPath('data.status', 'canceled');
    }

    /**
     * The older status endpoint of the owner's and manager's app (POST /orders/{uuid}/status) is no way round it.
     */
    public function test_the_older_status_endpoint_never_ends_a_pos_order_either(): void
    {
        $order = $this->openAsWaiter(2, ['send' => true, 'items' => [$this->line($this->tea, 2)]]);
        $reason = \App\Enums\CancelReason::staffValues()[0];
        $manager = $this->makeStaff(UserRole::MANAGER, $this->branch);

        foreach ([$this->owner, $manager] as $actor) {
            foreach ([['status' => 'delivered'], ['status' => 'canceled', 'reason' => $reason], ['status' => 'rejected', 'reason' => $reason]] as $body) {
                $response = $this->pos($actor, 'POST', "/orders/{$order['uuid']}/status", $body);
                $this->assertContains($response->status(), [404, 422], "{$body['status']} answered {$response->status()} for a POS order.");
            }
        }

        $fresh = Order::where('uuid', $order['uuid'])->firstOrFail();
        $this->assertSame('preparing', $fresh->status->value);
        $this->assertNull($fresh->closed_at);
    }

    public function test_another_branch_and_another_store_stay_out_of_reach(): void
    {
        $otherHall = Hall::create(['store_id' => $this->store->id, 'branch_id' => $this->otherBranch->id, 'name' => 'Ikkinchi filial zali']);
        $otherTable = $this->place($otherHall, 'B-1', 'table');
        $sibling = $this->openedOrder($this->pos($this->owner, 'POST', '/pos/orders', [
            'branch_id' => $this->otherBranch->id, 'channel' => 'pos_hall', 'table_id' => $otherTable->id, 'guests_count' => 2, 'items' => [$this->line($this->tea, 1)],
        ]));

        $foreignStore = $this->makeStore('Begona');
        $foreignBranch = $this->makeBranch($foreignStore, 'Begona filial');
        $foreignOwner = $this->makeStaff(UserRole::OWNER, null, $foreignStore);
        $foreign = $this->openedOrder($this->pos($foreignOwner, 'POST', '/pos/orders', ['branch_id' => $foreignBranch->id, 'channel' => 'pos_takeaway']));

        foreach ([$sibling, $foreign] as $order) {
            $item = (int) (OrderItem::where('order_id', $order->id)->value('id') ?? 1);
            $this->pos($this->token, 'GET', "/pos/orders/{$order->uuid}")->assertNotFound();
            $this->pos($this->token, 'GET', "/pos/orders/{$order->uuid}/bills")->assertNotFound();
            $this->pos($this->token, 'POST', "/pos/orders/{$order->uuid}/rounds", ['version' => 1, 'items' => [$this->line($this->tea, 1)]])->assertNotFound();
            $this->pos($this->token, 'POST', "/pos/orders/{$order->uuid}/send", ['version' => 1])->assertNotFound();
            $this->pos($this->token, 'POST', "/pos/orders/{$order->uuid}/items/{$item}/served", ['version' => 1])->assertNotFound();
            $this->pos($this->token, 'POST', "/pos/orders/{$order->uuid}/guests", ['version' => 1, 'guests_count' => 9])->assertNotFound();
            $this->pos($this->token, 'POST', "/pos/orders/{$order->uuid}/request-bill", ['version' => 1])->assertNotFound();
            $this->assertSame(1, (int) $order->refresh()->version);
        }

        // Naming another branch never widens the scope: the sibling branch is 403, a foreign store's branch 404
        foreach (['/pos/floor', '/pos/bootstrap', '/pos/catalog', '/pos/orders'] as $read) {
            $this->pos($this->token, 'GET', "{$read}?branch_id={$this->otherBranch->id}")->assertForbidden();
            $this->pos($this->token, 'GET', "{$read}?branch_id={$foreignBranch->id}")->assertNotFound();
        }
        $this->pos($this->token, 'POST', '/pos/orders', ['branch_id' => $this->otherBranch->id, 'channel' => 'pos_hall', 'guests_count' => 2])->assertForbidden();
        $this->pos($this->token, 'POST', '/pos/orders', ['branch_id' => $foreignBranch->id, 'channel' => 'pos_hall', 'guests_count' => 2])->assertNotFound();
        // The sibling branch's table is not a place of this branch
        $this->openPos($this->token, $otherTable)->assertStatus(422)->assertJsonValidationErrors('table_id');
        $this->assertSame(2, Order::count());

        // The owner's and the manager's pages
        foreach ([
            ['POST', '/owner/halls', ['branch_id' => $this->branch->id, 'name' => 'Yangi zal']],
            ['GET', '/owner/room-tariffs', []],
            ['GET', '/owner/audit-logs', []],
            ['GET', '/owner/printers', []],
        ] as [$method, $uri, $data]) {
            $status = $this->pos($this->token, $method, $uri, $data)->status();
            $this->assertSame(403, $status, "{$method} {$uri} answered {$status} to a waiter's panel token.");
        }
    }

    public function test_signing_out_everywhere_ends_the_browser_session(): void
    {
        $this->pos($this->token, 'GET', '/pos/floor')->assertOk();
        $this->withBearer($this->token)->postJson('/api/v1/auth/logout-all')->assertOk();

        $this->pos($this->token, 'GET', '/pos/floor')->assertUnauthorized();
        $this->openPos($this->token, $this->table)->assertUnauthorized();
        $this->assertSame(0, Order::count());
    }
}
