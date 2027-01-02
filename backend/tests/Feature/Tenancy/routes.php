<?php

/*
 * M4 stage 1: the manifest of tenant routes (docs/scale/M4_DESIGN.md 3.1), read by CrossTenantRouteTest and
 * ListLeakTest.
 *
 * routes: "METHOD uri" => [
 *   'params' => fn (array $s) => [...]   the path parameters naming side $s's records (TenancyWorld keys),
 *   'body'   => fn (array $s) => [...]   the JSON body (the query string of a GET); ids from $s, everything else the same
 *                                        for both sides, so that A's call and B's call differ in ids only,
 *   'ok'     => int | [actor => int|list<int>]   what A's own call answers per actor (owner, manager, cashier; device
 *                                        for a route behind auth:device): 2xx, or a 409/422 about the record's state
 *                                        or the body that only a found record can give. 401/403/404 here means the
 *                                        actor is refused for its own store too (permission): that actor's B call is
 *                                        still checked but proves nothing about the store,
 *   'device' => 'till' | 'kds' | 'display'   which of A's terminals calls a device route (default till),
 *   'self_refused' => [actor, ...]       actors whose `ok` is a refusal of A's own call that is not about the store
 *                                        (a 409/422 such as "only on a till"): counted like a 403,
 *   'phone' => true                      called with the phone's token by an actor who has one (<actor>_phone_token),
 *   'flag_off' => feature                the calls run with this feature off for A's store,
 *   'soft' => [key, ...]                 keys the route may ignore and replace (a branch-bound caller's branch_id is its own
 *                                        branch; an unknown variant id is a new variant): B's value alone may be answered 2xx,
 *                                        B unchanged and nothing of B shown,
 *   'logs_request' => [table => why]     tables where B's call may leave a log of exactly what it sent (ids it named),
 *   'filter' => true                     the ids are a list's filter: B's call may answer 2xx with A's own (or no) rows,
 *   'refused' => fn (array $json) => bool   a batch answering 200 refuses per item: whether B's call was refused,
 *   'not_ref' => [key => why]            id keys of the route's request rules (API spec) that name no store's record;
 *                                        every other `*_id`, `*_ids`, `*_uuid` key the entry does not send is sent with
 *                                        B's value on its own (TenancySuite::idKeys) and may only be refused or ignored,
 * ]
 * uncovered: routes no actor's own call gets through (2xx), with the reason; any other such route fails the pass.
 * not_tenant: routes outside the tenant prefixes (or under them but not tenant data), with the reason.
 * known: findings handed to the fixing agent; CrossTenantRouteTest::test_known_findings_are_fixed fails until each holds.
 */

use Illuminate\Database\Eloquent\Model;

$v = fn (Model $model): int => (int) $model->fresh()->version;
$o = fn (int|array $owner, int|array|null $manager = null, int|array|null $cashier = null): array => [
    'owner' => $owner,
    'manager' => $manager ?? $owner,
    'cashier' => $cashier ?? $owner,
];
$branch = fn (array $s) => ['branch_id' => $s['branch']->id];
// A receipt made on another device (App\Http\Requests\Fiscal\ManualMarkRules)
$mark = fn (string $sale, array $of = []) => fn (array $s) => $of + ['terminal' => 'KASSA-7', 'number' => '123', 'issued_at' => '2026-06-10T12:00:00+05:00', 'amount' => (string) $s[$sale]->total, 'reason' => 'Boshqa kassada'];
// The paid bill has one already: the same receipt again is the same answer
$marked = fn (array $s) => $mark('paid_bill', ['terminal' => $s['manual_mark']->terminal, 'number' => $s['manual_mark']->number])($s);

$pos = [
    'POST api/v1/pos/approvals' => [
        'body' => fn (array $s) => ['permission' => 'orders.void_item', 'user_id' => $s['manager']->id, 'pin' => '5926'],
        'self_refused' => ['owner', 'manager'], 'ok' => $o(422, 422, 201),
    ],
    'GET api/v1/pos/banquets' => ['body' => $branch, 'ok' => $o(200, 200, 200)],
    'POST api/v1/pos/banquets' => [
        'body' => fn (array $s) => [
            'branch_id' => $s['branch']->id, 'event_date' => '2026-09-12', 'slot' => 'evening', 'hall_ids' => [$s['banquet_hall']->id],
            'event_type' => 'toy', 'customer_name' => 'Yangi mijoz', 'guests_guaranteed' => 80, 'banquet_package_id' => $s['banquet_package']->id,
        ],
        'ok' => $o(201, 201, 403),
    ],
    'GET api/v1/pos/banquets/calendar' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'from' => '2026-08-01', 'to' => '2026-08-31'], 'ok' => $o(200)],
    'GET api/v1/pos/banquets/catalog' => ['body' => $branch, 'ok' => $o(200)],
    'GET api/v1/pos/banquets/osh-calculator' => ['body' => fn (array $s) => ['persons' => 100, 'branch_id' => $s['branch']->id], 'ok' => $o(200)],
    'GET api/v1/pos/banquets/shopping-list' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'from' => '2026-08-01', 'to' => '2026-08-31'], 'ok' => $o(200)],
    'GET api/v1/pos/banquets/shopping-list/export' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'from' => '2026-08-01', 'to' => '2026-08-31'], 'ok' => $o(200)],
    'GET api/v1/pos/banquets/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200)],
    'PATCH api/v1/pos/banquets/{uuid}' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid],
        'body' => fn (array $s) => ['guests_guaranteed' => 120, 'version' => $v($s['banquet'])],
        'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/pos/banquets/{uuid}/cancellation' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200, 200, 403)],
    'POST api/v1/pos/banquets/{uuid}/cancellation' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid],
        'body' => fn (array $s) => ['reason' => 'Mijoz voz kechdi'],
        'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/pos/banquets/{uuid}/contract' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200, 200, 403)],
    'POST api/v1/pos/banquets/{uuid}/contract/number' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200, 200, 403)],
    'POST api/v1/pos/banquets/{uuid}/freeze' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['banquet'])],
        'ok' => $o(200, 200, 403),
    ],
    'PATCH api/v1/pos/banquets/{uuid}/guests' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet_live']->uuid],
        'body' => fn (array $s) => ['guests_actual' => 90, 'version' => $v($s['banquet_live'])],
        'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/pos/banquets/{uuid}/payments' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200)],
    'PUT api/v1/pos/banquets/{uuid}/payments' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid],
        'body' => fn (array $s) => ['rows' => [
            ['uuid' => $s['banquet_row']->uuid, 'kind' => 'deposit', 'due_date' => '2026-06-16', 'amount' => '5000000'],
            ['kind' => 'final', 'due_date' => '2026-08-19', 'amount' => '14000000'],
        ]],
        'ok' => $o(200, 200, 403),
    ],
    'DELETE api/v1/pos/banquets/{uuid}/payments/transfers/{entry}' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid, 'entry' => $s['banquet_entry']->uuid],
        'body' => fn (array $s) => ['reason' => 'Xato kiritildi'],
        'ok' => $o(200, 200, 403),
    ],
    'POST api/v1/pos/banquets/{uuid}/payments/{row}/bank-transfer' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid, 'row' => $s['banquet_row']->uuid],
        'body' => fn (array $s) => ['amount' => '1000000', 'reference' => 'PP-7'],
        'ok' => $o(201, 201, 403),
    ],
    'POST api/v1/pos/banquets/{uuid}/payments/{row}/pay' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid, 'row' => $s['banquet_row']->uuid],
        'body' => fn (array $s) => ['tender' => 'cash'],
        'ok' => $o(409, 409, 201),
    ],
    'GET api/v1/pos/banquets/{uuid}/production-sheet' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200)],
    'GET api/v1/pos/banquets/{uuid}/production-sheet/export' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/banquets/{uuid}/settle' => ['params' => fn (array $s) => ['uuid' => $s['banquet_live']->uuid], 'ok' => $o(409, 409, 200)],
    'GET api/v1/pos/banquets/{uuid}/settlement' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/banquets/{uuid}/settlement/refund-excess' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet_live']->uuid],
        'body' => fn (array $s) => ['tender' => 'cash'],
        'ok' => $o(404),
    ],
    'PUT api/v1/pos/banquets/{uuid}/staff' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet']->uuid],
        'body' => fn (array $s) => ['user_ids' => [$s['waiter']->id]],
        'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/pos/banquets/{uuid}/staff' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/banquets/{uuid}/start' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet_conf']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['banquet_conf'])],
        'ok' => $o(200, 200, 200),
    ],
    'POST api/v1/pos/banquets/{uuid}/unfreeze' => [
        'params' => fn (array $s) => ['uuid' => $s['banquet_frozen']->uuid],
        'body' => fn (array $s) => ['reason' => 'Tuzatish', 'version' => $v($s['banquet_frozen'])],
        'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/pos/banquets/{uuid}/warnings' => ['params' => fn (array $s) => ['uuid' => $s['banquet']->uuid], 'ok' => $o(200)],

    'GET api/v1/pos/bill-print-requests' => ['ok' => ['device' => 200]],
    'POST api/v1/pos/bill-print-requests/{requestId}/printed' => ['params' => fn (array $s) => ['requestId' => $s['print_request']], 'ok' => ['device' => 200]],
    'POST api/v1/pos/bills/{uuid}/fiscal-retry' => ['params' => fn (array $s) => ['uuid' => $s['paid_bill']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/bills/{uuid}/payments' => [
        'params' => fn (array $s) => ['uuid' => $s['bill']->uuid],
        // the tender pays the bill's total: B's amount, not a reference to a record of B
        'soft' => ['tenders'],
        'body' => fn (array $s) => ['tenders' => [['tender' => 'cash', 'amount' => (string) $s['bill']->fresh()->total]]],
        'ok' => $o(409, 409, 200),
    ],
    'POST api/v1/pos/bills/{uuid}/print' => ['params' => fn (array $s) => ['uuid' => $s['bill']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/bills/{uuid}/print-request' => ['params' => fn (array $s) => ['uuid' => $s['bill']->uuid], 'ok' => $o(200)],
    'GET api/v1/pos/bills/{uuid}/qr' => ['params' => fn (array $s) => ['uuid' => $s['bill']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/bills/{uuid}/qr' => [
        'params' => fn (array $s) => ['uuid' => $s['bill']->uuid],
        'body' => fn (array $s) => ['provider' => 'click'],
        'ok' => $o(409, 409, 201),
    ],

    'GET api/v1/pos/bookings' => ['body' => $branch, 'ok' => $o(200)],
    'POST api/v1/pos/bookings' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'dining_table_id' => $s['free_table']->id, 'starts_at' => '2026-06-21T19:00:00+05:00', 'contact_name' => 'Yangi mehmon'],
        'ok' => $o(201),
    ],
    'GET api/v1/pos/bookings/calendar' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'from' => '2026-06-01', 'to' => '2026-06-30'], 'ok' => $o(200)],
    'GET api/v1/pos/bookings/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['booking']->uuid], 'ok' => $o(200)],
    'PATCH api/v1/pos/bookings/{uuid}' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid],
        'body' => fn (array $s) => ['guests_planned' => 7, 'version' => $v($s['booking'])],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/bookings/{uuid}/arrive' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid],
        'body' => fn (array $s) => ['guests' => 6, 'dining_table_id' => $s['free_table']->id, 'version' => $v($s['booking'])],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/bookings/{uuid}/cancel' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid],
        'body' => fn (array $s) => ['reason' => 'Mehmon kelmaydi', 'version' => $v($s['booking'])],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/bookings/{uuid}/confirm' => [
        'params' => fn (array $s) => ['uuid' => $s['booking_new']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['booking_new'])],
        'ok' => $o(200, 200, 200),
    ],
    'GET api/v1/pos/bookings/{uuid}/confirmation' => ['params' => fn (array $s) => ['uuid' => $s['booking']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/bookings/{uuid}/confirmation/send' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid],
        'body' => fn (array $s) => ['channel' => 'sms'],
        'ok' => $o(422),
    ],
    'POST api/v1/pos/bookings/{uuid}/deposits' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid],
        'body' => fn (array $s) => ['amount' => '20000', 'tender' => 'cash'],
        'ok' => $o(409, 409, 201),
    ],
    'POST api/v1/pos/bookings/{uuid}/deposits/{payment}/refund' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid, 'payment' => $s['deposit']->uuid],
        'body' => fn (array $s) => ['reason' => 'Qaytarildi', 'approval_token' => $s['approval']['pos.refund']],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/bookings/{uuid}/deposits/{payment}/retain' => [
        'params' => fn (array $s) => ['uuid' => $s['booking_cancelled']->uuid, 'payment' => $s['cancelled_deposit']->uuid],
        'body' => fn (array $s) => ['reason' => 'Ushlab qolindi'],
        'ok' => $o(200, 200, 403),
    ],
    'POST api/v1/pos/bookings/{uuid}/items' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid],
        'body' => fn (array $s) => ['product_variant_id' => $s['variant']->id, 'quantity' => '3'],
        'ok' => $o(201),
    ],
    'PATCH api/v1/pos/bookings/{uuid}/items/{item}' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid, 'item' => $s['booking_item']->id],
        'body' => fn (array $s) => ['quantity' => '4'],
        'ok' => $o(200),
    ],
    'DELETE api/v1/pos/bookings/{uuid}/items/{item}' => [
        'params' => fn (array $s) => ['uuid' => $s['booking']->uuid, 'item' => $s['booking_item']->id],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/bookings/{uuid}/no-show' => [
        'params' => fn (array $s) => ['uuid' => $s['booking_late']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['booking_late'])],
        'ok' => $o(200, 200, 200),
    ],

    'GET api/v1/pos/bootstrap' => ['body' => $branch, 'ok' => $o(200)],
    'GET api/v1/pos/catalog' => ['body' => fn (array $s) => ['store_id' => $s['store']->id, 'branch_id' => $s['branch']->id], 'ok' => $o(200)],
    'GET api/v1/pos/clock' => ['ok' => $o(200)],
    'POST api/v1/pos/clock/in' => ['ok' => $o(403, 403, 409)],
    'POST api/v1/pos/clock/out' => ['ok' => $o(403, 403, 200)],

    'GET api/v1/pos/customer-accounts' => ['ok' => $o(200)],
    'POST api/v1/pos/customer-accounts' => [
        'body' => fn (array $s) => ['name' => 'Yangi nasiya', 'branch_id' => $s['branch']->id, 'approval_token' => $s['approval']['customer_accounts.manage']],
        'ok' => $o(201),
    ],
    'GET api/v1/pos/customer-accounts/debtors' => ['ok' => $o(200)],
    'GET api/v1/pos/customer-accounts/members/lookup' => ['body' => fn (array $s) => ['code' => $s['member']->code], 'ok' => $o(200)],
    'GET api/v1/pos/customer-accounts/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['account']->uuid], 'ok' => $o(200)],
    'PATCH api/v1/pos/customer-accounts/{uuid}' => [
        'params' => fn (array $s) => ['uuid' => $s['account']->uuid],
        'body' => fn (array $s) => ['note' => 'Yangilandi', 'approval_token' => $s['approval']['customer_accounts.manage']],
        'ok' => $o(200, 403, 200),
    ],
    'POST api/v1/pos/customer-accounts/{uuid}/adjustments' => [
        'params' => fn (array $s) => ['uuid' => $s['account']->uuid],
        'body' => fn (array $s) => ['amount' => '1000', 'note' => 'Tuzatish'],
        'ok' => $o(201, 403, 403),
    ],
    'GET api/v1/pos/customer-accounts/{uuid}/corporate-statement' => ['params' => fn (array $s) => ['uuid' => $s['corporate']->uuid], 'body' => fn (array $s) => ['month' => '2026-06'], 'ok' => $o(200, 200, 403)],
    'GET api/v1/pos/customer-accounts/{uuid}/corporate-statement/export' => ['params' => fn (array $s) => ['uuid' => $s['corporate']->uuid], 'body' => fn (array $s) => ['month' => '2026-06'], 'ok' => $o(200, 200, 403)],
    'GET api/v1/pos/customer-accounts/{uuid}/members' => ['params' => fn (array $s) => ['uuid' => $s['corporate']->uuid], 'ok' => $o(200, 403, 403)],
    'POST api/v1/pos/customer-accounts/{uuid}/members' => [
        'params' => fn (array $s) => ['uuid' => $s['corporate']->uuid],
        'body' => fn (array $s) => ['name' => 'Yangi xodim'],
        'ok' => $o(201, 403, 403),
    ],
    'POST api/v1/pos/customer-accounts/{uuid}/members/bulk' => [
        'params' => fn (array $s) => ['uuid' => $s['corporate']->uuid],
        'body' => fn (array $s) => ['lines' => "Ali Valiyev, +998901234567"],
        'ok' => $o(201, 403, 403),
    ],
    'PATCH api/v1/pos/customer-accounts/{uuid}/members/{member}' => [
        'params' => fn (array $s) => ['uuid' => $s['corporate']->uuid, 'member' => $s['member']->uuid],
        'body' => fn (array $s) => ['note' => 'Yangilandi'],
        'ok' => $o(200, 403, 403),
    ],
    // Wave U-1: the debt reminder. The preview answers for whoever manages accounts; the send finds the account and
    // then refuses (422 no_telegram: the world's debtor is not a customer of the bot), which only a found account gives
    // (`branch_id` is optional and only read for a store-wide caller: a branch manager's is their own branch)
    'GET api/v1/pos/customer-accounts/{uuid}/reminder' => ['params' => fn (array $s) => ['uuid' => $s['account']->uuid], 'ok' => $o(200, 200, 403)],
    'POST api/v1/pos/customer-accounts/{uuid}/reminder' => [
        'params' => fn (array $s) => ['uuid' => $s['account']->uuid],
        'ok' => $o(422, 422, 403),
    ],
    'POST api/v1/pos/customer-accounts/{uuid}/repayments' => [
        'params' => fn (array $s) => ['uuid' => $s['account']->uuid],
        // By card: a cash repayment needs the till's open shift (409 repayment_needs_shift; audit au1 F1)
        'body' => fn (array $s) => ['amount' => '1000', 'tender' => 'card'],
        'ok' => $o(201, 201, 201),
    ],
    'GET api/v1/pos/customer-accounts/{uuid}/statement' => ['params' => fn (array $s) => ['uuid' => $s['account']->uuid], 'ok' => $o(200)],

    'POST api/v1/pos/display/cart' => [
        'body' => fn (array $s) => ['state' => 'cart', 'seq' => 1, 'lines' => [['name' => 'Choy', 'qty' => '1', 'price' => '5000', 'total' => '5000']], 'subtotal' => '5000', 'total' => '5000'],
        'ok' => ['device' => 200],
    ],
    'GET api/v1/pos/display/queue' => ['ok' => ['device' => 200], 'device' => 'display'],
    'GET api/v1/pos/display/state' => ['ok' => ['device' => 200], 'device' => 'display'],
    'POST api/v1/pos/bills/{uuid}/fiscal-manual' => ['params' => fn (array $s) => ['uuid' => $s['paid_bill']->uuid], 'body' => $marked, 'ok' => $o(200, 200, 403)],
    'GET api/v1/pos/fiscal-receipts/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['fiscal_receipt']->uuid], 'ok' => $o(200)],
    'GET api/v1/pos/floor' => ['body' => $branch, 'ok' => $o(200)],
    'GET api/v1/pos/kitchen-tickets' => ['ok' => ['device' => 200]],
    'GET api/v1/pos/kitchen-tickets/silent' => ['body' => $branch, 'ok' => $o(200)],
    'POST api/v1/pos/kitchen-tickets/{requestId}/claim' => ['params' => fn (array $s) => ['requestId' => $s['kitchen_ticket']], 'ok' => ['device' => 200]],
    'POST api/v1/pos/kitchen-tickets/{requestId}/dismiss' => ['params' => fn (array $s) => ['requestId' => $s['kitchen_ticket_closed']], 'ok' => ['device' => 200]],
    'POST api/v1/pos/kitchen-tickets/{requestId}/printed' => ['params' => fn (array $s) => ['requestId' => $s['kitchen_ticket_printed']], 'ok' => ['device' => 200]],
    'GET api/v1/pos/lan' => ['ok' => ['device' => 200]],

    'GET api/v1/pos/orders' => ['body' => $branch, 'ok' => $o(200)],
    'POST api/v1/pos/orders' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'channel' => 'pos_hall', 'table_id' => $s['free_table']->id, 'guests_count' => 2,
            'items' => [['variant_id' => $s['tea']->uuid, 'quantity' => 1]]],
        'ok' => $o(201),
    ],
    'GET api/v1/pos/orders/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['order']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/orders/{uuid}/accept' => [
        'params' => fn (array $s) => ['uuid' => $s['online_order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['online_order'])],
        'ok' => $o(200),
    ],
    'GET api/v1/pos/orders/{uuid}/bills' => ['params' => fn (array $s) => ['uuid' => $s['billed_order']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/orders/{uuid}/bills' => [
        'params' => fn (array $s) => ['uuid' => $s['order2']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order2']), 'mode' => 'single'],
        'ok' => $o(201),
    ],
    'POST api/v1/pos/orders/{uuid}/call' => ['params' => fn (array $s) => ['uuid' => $s['ready_order']->uuid], 'ok' => $o(200, 200, 200)],
    'POST api/v1/pos/orders/{uuid}/cancel' => [
        'params' => fn (array $s) => ['uuid' => $s['order2']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order2']), 'reason' => 'Mehmon ketdi', 'approval_token' => $s['approval']['orders.cancel']],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/charges/{charge}/restore' => [
        'params' => fn (array $s) => ['uuid' => $s['order2']->uuid, 'charge' => 'service_charge'],
        'body' => fn (array $s) => ['version' => $v($s['order2'])],
        'ok' => $o(200, 200, 200),
    ],
    'POST api/v1/pos/orders/{uuid}/charges/{charge}/waive' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'charge' => 'service_charge'],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'reason' => 'Mehmon norozi', 'approval_token' => $s['approval']['orders.discount']],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/close' => ['params' => fn (array $s) => ['uuid' => $s['billed_order']->uuid], 'ok' => $o(409)],
    'POST api/v1/pos/orders/{uuid}/courses/{course}/send' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'course' => 2],
        'body' => fn (array $s) => ['version' => $v($s['order'])],
        'ok' => $o(200, 200, 200),
    ],
    'POST api/v1/pos/orders/{uuid}/discount' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'kind' => 'percent', 'value' => 5, 'reason' => 'Doimiy mijoz'],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/guests' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'guests_count' => 3],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/handed' => ['params' => fn (array $s) => ['uuid' => $s['queue_order']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/orders/{uuid}/items/{item}/seat' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'item' => $s['held_item']->id],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'seat_no' => 1],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/items/{item}/served' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'item' => $s['item']->id],
        'body' => fn (array $s) => ['version' => $v($s['order'])],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/items/{item}/move' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'item' => $s['held_item']->id],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'to_order_uuid' => $s['order2']->uuid],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/items/{item}/void' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'item' => $s['held_item']->id],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'reason' => 'Xato'],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/items/{item}/weight' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'item' => $s['weight_item']->id],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'quantity' => '1.2'],
        'ok' => $o(200),
    ],
    'GET api/v1/pos/orders/{uuid}/merge-preview' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['source_uuid' => $s['order2']->uuid],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/merge' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'source_uuid' => $s['order2']->uuid, 'source_version' => $v($s['order2'])],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/move' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'table_id' => $s['free_table']->id],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/packaging/{rule}/remove' => [
        'params' => fn (array $s) => ['uuid' => $s['pack_order']->uuid, 'rule' => $s['packaging_rule']->id],
        'body' => fn (array $s) => ['version' => $v($s['pack_order']), 'reason' => 'Kerak emas'],
        'ok' => $o(200, 200, 200),
    ],
    'POST api/v1/pos/orders/{uuid}/packaging/{rule}/restore' => [
        'params' => fn (array $s) => ['uuid' => $s['unpack_order']->uuid, 'rule' => $s['packaging_rule']->id],
        'body' => fn (array $s) => ['version' => $v($s['unpack_order'])],
        'ok' => $o(200, 200, 200),
    ],
    'PUT api/v1/pos/orders/{uuid}/pickup-time' => [
        'params' => fn (array $s) => ['uuid' => $s['pickup_order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['pickup_order']), 'pickup_at' => '2026-06-10T14:00:00+05:00'],
        'ok' => $o(200, 200, 200),
    ],
    'POST api/v1/pos/orders/{uuid}/promo' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'code' => $s['promo_code']->code],
        'ok' => $o(200, 200, 200),
    ],
    'DELETE api/v1/pos/orders/{uuid}/promo' => [
        'params' => fn (array $s) => ['uuid' => $s['promo_order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['promo_order'])],
        'ok' => $o(200, 200, 200),
    ],
    'POST api/v1/pos/orders/{uuid}/ready' => ['params' => fn (array $s) => ['uuid' => $s['queue_order']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/orders/{uuid}/reject' => [
        'params' => fn (array $s) => ['uuid' => $s['online_order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['online_order']), 'reason' => 'Mahsulot tugadi', 'cancel_reason' => 'out_of_stock', 'approval_token' => $s['approval']['orders.cancel']],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/request-bill' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order'])],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/rounds' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'items' => [['variant_id' => $s['tea']->uuid, 'quantity' => 1]]],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/send' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order'])],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/table-label' => [
        'params' => fn (array $s) => ['uuid' => $s['queue_order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['queue_order']), 'table_label' => '12'],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/orders/{uuid}/transfer' => [
        'params' => fn (array $s) => ['uuid' => $s['order']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['order']), 'waiter_id' => $s['waiter']->id, 'reason' => 'Smena', 'approval_token' => $s['approval']['orders.transfer']],
        'ok' => $o(200),
    ],
    'GET api/v1/pos/pickup-slots' => ['body' => $branch, 'ok' => $o(200)],
    'GET api/v1/pos/qr/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['qr']->uuid], 'ok' => $o(200)],
    'DELETE api/v1/pos/qr/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['qr']->uuid], 'body' => fn (array $s) => ['reason' => 'Bekor'], 'ok' => $o(200)],
    'POST api/v1/pos/qr/{uuid}/simulate-paid' => ['params' => fn (array $s) => ['uuid' => $s['qr']->uuid], 'ok' => $o(200, 200, 200)],
    'GET api/v1/pos/queue' => ['body' => $branch, 'ok' => $o(200)],
    'POST api/v1/pos/queue/blocks' => ['body' => $branch, 'self_refused' => ['owner', 'manager'], 'ok' => $o(422, 422, 200)],
    'GET api/v1/pos/order-refunds' => ['ok' => $o(200)],
    'POST api/v1/pos/order-refunds/{uuid}/pay' => ['params' => fn (array $s) => ['uuid' => $s['refund_order']->uuid], 'body' => fn (array $s) => ['shift_uuid' => $s['shift']->uuid, 'amount' => (string) $s['refund_order']->total_price], 'ok' => $o(200)],
    'POST api/v1/pos/payments/{uuid}/tender' => [
        'params' => fn (array $s) => ['uuid' => $s['payment']->uuid],
        'body' => fn (array $s) => ['from' => 'cash', 'to' => 'qr', 'reason' => 'Karta edi', 'approval_token' => $s['approval']['pos.refund']],
        'ok' => $o(409, 409, 200),
    ],
    'POST api/v1/pos/refunds' => [
        'body' => fn (array $s) => ['payment_uuid' => $s['payment']->uuid, 'amount' => '500', 'reason' => 'Qaytarish', 'approval_token' => $s['approval']['pos.refund']],
        'ok' => $o(409, 409, 201),
    ],
    'POST api/v1/pos/shifts' => ['body' => fn (array $s) => ['opening_cash' => '1000'], 'self_refused' => ['owner', 'manager'], 'ok' => $o(422, 422, 409)],
    'GET api/v1/pos/shifts' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'GET api/v1/pos/shifts/current' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'GET api/v1/pos/shifts/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['shift']->uuid], 'ok' => $o(200)],
    'PUT api/v1/pos/shifts/{uuid}/opening' => [
        'params' => fn (array $s) => ['uuid' => $s['shift']->uuid],
        'body' => fn (array $s) => ['opening_cash' => '1000', 'approval_token' => $s['approval']['orders.cancel']],
        'ok' => $o(200),
    ],
    'PUT api/v1/pos/shifts/{uuid}/bank-report' => [
        'params' => fn (array $s) => ['uuid' => $s['shift']->uuid],
        'body' => fn (array $s) => ['source' => 'manual', 'bank_total' => '0', 'bank_count' => 0],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/shifts/{uuid}/cash-movements' => [
        'params' => fn (array $s) => ['uuid' => $s['shift']->uuid],
        'body' => fn (array $s) => ['type' => 'cash_in', 'category' => 'other', 'amount' => '1000', 'note' => 'Maydalash uchun', 'approval_token' => $s['approval']['pos.cash_in_out']],
        'ok' => $o(201),
    ],
    'POST api/v1/pos/shifts/{uuid}/close' => [
        'params' => fn (array $s) => ['uuid' => $s['shift']->uuid],
        'body' => fn (array $s) => ['counted_breakdown' => [], 'force' => true, 'reason' => 'Tekshiruv', 'approval_token' => $s['approval']['orders.cancel']],
        'ok' => $o(200),
    ],
    'GET api/v1/pos/shifts/{uuid}/x-report' => ['params' => fn (array $s) => ['uuid' => $s['shift']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/sync' => [
        'body' => fn (array $s) => ['operations' => [[
            'op_id' => '6f1d2c3b-4a59-4e1f-9a7b-0c1d2e3f4a5b', 'seq' => 2, 'type' => 'order.open', 'staff_id' => $s['cashier']->id, 'occurred_at' => '2026-06-10T06:55:00Z',
            'payload' => ['order' => '7a2e3d4c-5b6a-4f20-8b9c-1d2e3f4a5b6c', 'local_number' => 'K1-001', 'channel' => 'pos_hall', 'table_id' => $s['free_table']->id, 'guests_count' => 2,
                'items' => [['line_id' => '8b3f4e5d-6c7b-4031-9cad-2e3f4a5b6c7d', 'variant_id' => $s['tea']->uuid, 'quantity' => '1', 'unit_price' => '5000']]],
        ]]],
        'logs_request' => ['pos_sync_operations' => 'a rejected operation is kept as the till sent it (payload with the ids it named; staff_id only when the staff member is of this store, M4 fix T-1)'],
        'refused' => fn (array $json) => collect($json['data']['results'] ?? [])->every(fn ($result) => !in_array($result['status'] ?? null, ['applied', 'duplicate'], true)),
        'ok' => ['device' => 200],
    ],
    'GET api/v1/pos/sync/errors' => ['body' => $branch, 'ok' => $o(200)],
    'POST api/v1/pos/sync/errors/{opId}/resolve' => [
        'params' => fn (array $s) => ['opId' => $s['sync_error']],
        'body' => fn (array $s) => ['resolution' => 'dismissed', 'note' => 'Tekshirildi'],
        'ok' => $o(200, 200, 403),
    ],
    // Wave X (au3 H1). The world's payment is on a bill: attaching it again changes nothing (200), only for a payment
    // that was found. Round 2: the refund gives back the world's unallocated card payment (201; asked again by the
    // next actor: the same refund, 201)
    'POST api/v1/pos/sync/payments/{payment}/attach' => ['params' => fn (array $s) => ['payment' => $s['payment']->uuid], 'ok' => $o(200, 200, 403)],
    'POST api/v1/pos/sync/payments/{payment}/refund' => [
        'params' => fn (array $s) => ['payment' => $s['unallocated_payment']->uuid],
        'body' => fn (array $s) => ['reason' => 'Qaytarish'],
        'ok' => $o(201, 201, 403),
    ],
    'GET api/v1/pos/sync/status' => ['ok' => ['device' => 200]],
    'PUT api/v1/pos/tables/{id}/state' => [
        'params' => fn (array $s) => ['id' => $s['free_table']->id],
        'body' => fn (array $s) => ['state' => 'cleaning'],
        'ok' => $o(200),
    ],
    'GET api/v1/pos/tips' => ['body' => fn (array $s) => ['shift_uuid' => $s['shift']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/tips/{uuid}/corrections' => [
        'params' => fn (array $s) => ['uuid' => $s['tip']->uuid],
        'body' => fn (array $s) => ['amount' => '1000', 'mode' => 'personal', 'staff_id' => $s['waiter']->id, 'reason' => 'Xato', 'approval_token' => $s['approval']['tips.manage']],
        'ok' => $o(200),
    ],
    'POST api/v1/pos/vouchers/sell' => [
        'body' => fn (array $s) => ['face_value' => '50000', 'tender' => 'cash', 'branch_id' => $s['branch']->id],
        'ok' => $o(409, 409, 201),
    ],
    'GET api/v1/pos/vouchers/{code}' => ['params' => fn (array $s) => ['code' => $s['voucher_code']], 'ok' => $o(200)],
    'GET api/v1/pos/waitlist' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'POST api/v1/pos/waitlist' => [
        'body' => fn (array $s) => ['guest_name' => 'Yangi navbat', 'party_size' => 2, 'branch_id' => $s['branch']->id],
        'ok' => $o(201, 201, 403),
    ],
    'PATCH api/v1/pos/waitlist/{uuid}' => [
        'params' => fn (array $s) => ['uuid' => $s['waitlist']->uuid],
        'body' => fn (array $s) => ['party_size' => 4, 'version' => $v($s['waitlist'])],
        'ok' => $o(200, 200, 403),
    ],
    'POST api/v1/pos/waitlist/{uuid}/cancel' => [
        'params' => fn (array $s) => ['uuid' => $s['waitlist']->uuid],
        'body' => fn (array $s) => ['reason' => 'Ketdi', 'version' => $v($s['waitlist'])],
        'ok' => $o(200, 200, 403),
    ],
    'POST api/v1/pos/waitlist/{uuid}/no-show' => [
        'params' => fn (array $s) => ['uuid' => $s['waitlist']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['waitlist'])],
        'ok' => $o(200, 200, 403),
    ],
    'POST api/v1/pos/waitlist/{uuid}/notify' => [
        'params' => fn (array $s) => ['uuid' => $s['waitlist']->uuid],
        'body' => fn (array $s) => ['version' => $v($s['waitlist'])],
        'ok' => $o(200, 200, 403),
    ],
    'POST api/v1/pos/waitlist/{uuid}/seat' => [
        'params' => fn (array $s) => ['uuid' => $s['waitlist']->uuid],
        'body' => fn (array $s) => ['dining_table_id' => $s['free_table']->id, 'version' => $v($s['waitlist'])],
        'ok' => $o(200, 200, 403),
    ],
];

$id = fn (string $key, string $name = 'id') => fn (array $s) => [$name => $s[$key]->id];
$uuid = fn (string $key, string $name = 'uuid') => fn (array $s) => [$name => $s[$key]->uuid];
$period = fn (array $s) => ['branch_id' => $s['branch']->id, 'from' => '2026-06-01', 'to' => '2026-06-10'];

$owner = [
    'GET api/v1/owner/analytics' => ['body' => fn (array $s) => ['period' => 'week', 'branch_id' => $s['branch']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/audit-logs' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'user_id' => $s['cashier']->id], 'filter' => true, 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/auto-guest-items' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/auto-guest-items' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'hall_id' => $s['hall']->id, 'product_variant_id' => $s['variant']->id, 'quantity_per_guest' => '1'],
        'ok' => $o(201, 403, 403),
    ],
    'PATCH api/v1/owner/auto-guest-items/{id}' => ['params' => $id('auto_guest_item'), 'body' => fn (array $s) => ['quantity_per_guest' => '2'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/auto-guest-items/{id}' => ['params' => $id('auto_guest_item'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/batch-plans' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'POST api/v1/owner/batch-plans' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'product_id' => $s['plov_product']->id, 'time' => '19:00', 'quantity' => '5'],
        'ok' => $o(201, 201, 403),
    ],
    'DELETE api/v1/owner/batch-plans/{id}' => ['params' => $id('batch_plan'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/batch-writeoffs' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/batch-yield' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/batches' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'POST api/v1/owner/batches' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'product_id' => $s['plov2_product']->id, 'quantity' => '5'], 'ok' => $o(201, 201, 403)],
    'POST api/v1/owner/batches/{id}/adjust' => ['params' => $id('batch'), 'body' => fn (array $s) => ['add' => '1', 'reason' => 'Yana pishdi'], 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/batches/{id}/close' => ['params' => $id('batch'), 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/batches/{id}/reopen' => ['params' => $id('batch'), 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/batches/{id}/write-off' => ['params' => $id('batch'), 'body' => fn (array $s) => ['quantity' => '1', 'reason' => 'spoiled'], 'ok' => $o(201, 201, 403)],
    'GET api/v1/owner/billing/entitlements' => ['ok' => $o(200)],
    'GET api/v1/owner/branch-variants' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/branch-variants' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'product_id' => $s['product']->id, 'product_variant_id' => $s['variant']->id, 'is_active' => false],
        'soft' => ['branch_id'], 'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/owner/branches' => ['ok' => $o(200)],
    'POST api/v1/owner/branches' => ['body' => fn (array $s) => ['name' => 'Yangi filial', 'address' => 'Chilonzor 1', 'region_id' => $s['region'], 'district_id' => $s['district'], 'latitude' => 41.3, 'longitude' => 69.2], 'ok' => $o(201, 403, 403)],
    'GET api/v1/owner/branches/{branch}/business-days' => ['params' => $id('branch', 'branch'), 'body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-10'], 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/branches/{branch}/packaging-rules' => ['params' => $id('branch', 'branch'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/branches/{branch}/packaging-rules' => [
        'params' => $id('branch', 'branch'),
        'body' => fn (array $s) => ['name' => 'Quti', 'basis' => 'item', 'product_id' => $s['product']->id, 'unit_price' => '500', 'order_types' => ['takeaway']],
        'ok' => $o(201, 403, 403),
    ],
    'PUT api/v1/owner/branches/{branch}/packaging-rules/{rule}' => [
        'params' => fn (array $s) => ['branch' => $s['branch']->id, 'rule' => $s['packaging_rule']->id],
        'body' => fn (array $s) => ['unit_price' => '1500'],
        'ok' => $o(200, 403, 403),
    ],
    'DELETE api/v1/owner/branches/{branch}/packaging-rules/{rule}' => ['params' => fn (array $s) => ['branch' => $s['branch']->id, 'rule' => $s['packaging_rule']->id], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/branches/{branch}/pickup-settings' => ['params' => $id('branch', 'branch'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/branches/{branch}/pickup-settings' => ['params' => $id('branch', 'branch'), 'body' => fn (array $s) => ['pickup_slot_minutes' => 15], 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/branches/{branch}/terminal-flow' => ['params' => $id('branch', 'branch'), 'body' => fn (array $s) => ['ask_bank_total' => true], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/branches/{id}' => ['params' => $id('branch'), 'ok' => $o(200)],
    'PATCH api/v1/owner/branches/{id}' => ['params' => $id('branch'), 'body' => fn (array $s) => ['phone' => '+998901112233'], 'ok' => $o(200, 200, 403)],
    'DELETE api/v1/owner/branches/{id}' => ['params' => $id('spare_branch'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/branches/{id}/attached' => ['params' => $id('branch'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/branches/{id}/booking-rules' => ['params' => $id('branch'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/branches/{id}/booking-rules' => ['params' => $id('branch'), 'body' => fn (array $s) => ['table_slot_minutes' => 120], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/branches/{id}/label-settings' => ['params' => $id('branch'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/branches/{id}/label-settings' => ['params' => $id('branch'), 'body' => fn (array $s) => ['size' => '58x40'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/branches/{id}/pos-settings' => ['params' => $id('branch'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/branches/{id}/pos-settings' => ['params' => $id('branch'), 'body' => fn (array $s) => ['pos_settings' => ['screen_lock_minutes' => 5]], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/brands' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/owner/brands' => ['body' => fn (array $s) => ['name' => 'Yangi brend', 'short_code' => 'YB'], 'ok' => $o(201, 403, 403)],
    'PATCH api/v1/owner/brands/{id}' => ['params' => $id('brand'), 'body' => fn (array $s) => ['color' => '#112233'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/brands/{id}' => ['params' => $id('brand'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/brands/{id}/branches' => ['params' => $id('brand'), 'body' => fn (array $s) => ['branches' => [['branch_id' => $s['branch']->id, 'is_active' => true]]], 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/brands/{id}/channels' => ['params' => $id('brand'), 'body' => fn (array $s) => ['channels' => [['channel' => 'telegram', 'is_hidden' => true]]], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/categories' => ['ok' => $o(200)],
    'POST api/v1/owner/categories' => ['body' => fn (array $s) => ['name' => 'Yangi'], 'ok' => $o(403)],
    'GET api/v1/owner/channel-commissions' => ['ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/channel-commissions' => ['body' => fn (array $s) => ['rates' => [['channel' => 'aggregator', 'percent' => 20]]], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/combos' => ['ok' => $o(200)],
    'POST api/v1/owner/combos' => [
        'body' => fn (array $s) => ['product_id' => $s['product']->id, 'slots' => [['name' => 'Ichimlik', 'options' => [['variant_id' => $s['tea']->id, 'is_default' => true]]]]],
        'ok' => $o(201, 403, 403),
    ],
    'PUT api/v1/owner/combos/{id}' => [
        'params' => $id('combo'),
        'body' => fn (array $s) => ['slots' => [['name' => 'Ichimlik', 'options' => [['variant_id' => $s['variant']->id, 'is_default' => true]]]]],
        'ok' => $o(200, 403, 403),
    ],
    'DELETE api/v1/owner/combos/{id}' => ['params' => $id('combo'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/combos/{id}/preview' => ['params' => $id('combo'), 'body' => fn (array $s) => ['channel' => 'pos_hall'], 'ok' => $o(200)],
    'GET api/v1/owner/daily-menu' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'date' => '2026-06-10'], 'ok' => $o(200)],
    'PUT api/v1/owner/daily-menu' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'date' => '2026-06-11', 'product_ids' => [$s['product']->id]], 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/daily-menu/copy' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'date' => '2026-06-11', 'from_date' => '2026-06-10'], 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/daily-menu/rotation' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'product_ids' => [$s['product']->id]], 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/delivery-zones' => ['ok' => $o(200, 403, 403)],
    'POST api/v1/owner/delivery-zones' => [
        'body' => fn (array $s) => ['name' => 'Yangi zona', 'branch_id' => $s['branch']->id, 'polygon' => ['type' => 'Polygon', 'coordinates' => [[[69.21, 41.29], [69.29, 41.29], [69.29, 41.33], [69.21, 41.33], [69.21, 41.29]]]]],
        'ok' => $o(201, 403, 403),
    ],
    'GET api/v1/owner/delivery-zones/{id}' => ['params' => $id('zone'), 'ok' => $o(200, 403, 403)],
    'PATCH api/v1/owner/delivery-zones/{id}' => ['params' => $id('zone'), 'body' => fn (array $s) => ['delivery_price' => 12000], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/delivery-zones/{id}' => ['params' => $id('zone'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/delivery-pricing' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/delivery-pricing' => [
        'body' => fn (array $s) => ['branches' => [['branch_id' => $s['branch']->id, 'base_fee' => 9000, 'included_km' => 2, 'per_km_fee' => 1500, 'max_fee' => 30000]]],
        'ok' => $o(200, 403, 403),
    ],
    'GET api/v1/owner/delivery-pricing/table' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'base_fee' => 9000, 'included_km' => 2, 'per_km_fee' => 1500, 'max_fee' => 30000],
        'ok' => $o(200, 403, 403),
    ],
    'GET api/v1/owner/devices' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/owner/devices/pairing-codes' => ['body' => fn (array $s) => ['type' => 'pos', 'branch_id' => $s['branch']->id, 'name' => 'Kassa 2'], 'ok' => $o(201, 201, 403)],
    'PATCH api/v1/owner/devices/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['kds']['device']->uuid], 'body' => fn (array $s) => ['name' => 'Oshxona'], 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/devices/{uuid}/revoke' => ['params' => fn (array $s) => ['uuid' => $s['kds']['device']->uuid], 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/dining-tables' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/dining-tables' => ['body' => fn (array $s) => ['hall_id' => $s['hall']->id, 'name' => 'Stol 9'], 'ok' => $o(201, 201, 403)],
    'PUT api/v1/owner/dining-tables/layout' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'tables' => [['id' => $s['free_table']->id, 'layout' => ['x' => 10, 'y' => 10, 'w' => 2, 'h' => 2]]]],
        'ok' => $o(200, 200, 403),
    ],
    'PATCH api/v1/owner/dining-tables/{id}' => ['params' => $id('free_table'), 'body' => fn (array $s) => ['seats' => 6], 'ok' => $o(200, 200, 403)],
    'DELETE api/v1/owner/dining-tables/{id}' => ['params' => $id('free_table'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/employees' => ['ok' => $o(200, 403, 403)],
    'POST api/v1/owner/employees/invite' => ['body' => fn (array $s) => ['role' => 'waiter', 'name' => 'Yangi ofitsiant', 'branch_id' => $s['branch']->id], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/employees/{id}/unpaid' => ['params' => $id('cook'), 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/employees/{id}' => ['params' => $id('cook'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/employees/{id}/transfer' => ['params' => $id('cook'), 'body' => fn (array $s) => ['branch_id' => $s['branch']->id], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/finance' => ['ok' => $o(200, 403, 403)],
    'GET api/v1/owner/finance/ledger' => ['ok' => $o(200, 403, 403)],
    // T2: the period statement; no id in the request, the store is the caller's own
    'GET api/v1/owner/finance/statement' => ['body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-30'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/finance/statement/export' => ['body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-30', 'format' => 'csv'], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/finance/top-up' => ['body' => fn (array $s) => ['amount' => 100000, 'provider' => 'click'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/finance/wallet' => ['ok' => $o(200, 403, 403)],
    'GET api/v1/owner/fiscal/bank-reports' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/fiscal/bank-reports/{uuid}' => ['params' => $uuid('shift'), 'body' => fn (array $s) => ['bank_total' => '0', 'note' => 'Tekshirildi'], 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/fiscal/devices/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['till']['device']->uuid], 'body' => fn (array $s) => ['smart_kassa' => false], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/fiscal/ofd-marketplace' => ['ok' => $o(200)],
    'GET api/v1/owner/fiscal/readiness' => ['ok' => $o(200)],
    'GET api/v1/owner/fiscal/receipts' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/fiscal/receipts/{uuid}' => ['params' => $uuid('fiscal_receipt'), 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/fiscal/receipts/{uuid}/manual' => ['params' => $uuid('failed_receipt'), 'body' => $mark('failed_receipt'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/fiscal/receipts/{uuid}/manual/photo' => ['params' => $uuid('fiscal_receipt'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/fiscal/receipts/{uuid}/rebuild-preview' => ['params' => $uuid('failed_receipt'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/fiscal/receipts/{uuid}/retry' => ['params' => $uuid('failed_receipt'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/fiscal/settings' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/fiscal/settings' => ['body' => fn (array $s) => ['tax_regime' => 'vat'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/fiscal/terminal-flow' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    // Wave P: the UzQR credentials (a till's key is write-only; removing it is the body both sides can send alike)
    'GET api/v1/owner/fiscal/uzqr' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/fiscal/uzqr/tills/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['till']['device']->uuid], 'body' => fn (array $s) => ['remove_api_key' => true], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/halls' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/halls' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'name' => 'Ayvon'], 'ok' => $o(201, 201, 403)],
    'PATCH api/v1/owner/halls/{id}' => ['params' => $id('hall'), 'body' => fn (array $s) => ['sort_order' => 3], 'ok' => $o(200, 200, 403)],
    'DELETE api/v1/owner/halls/{id}' => ['params' => $id('banquet_hall'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/ingredients' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'POST api/v1/owner/ingredients' => ['body' => fn (array $s) => ['name' => 'Sabzi'], 'ok' => $o(201, 403, 403)],
    'PATCH api/v1/owner/ingredients/{id}' => ['params' => $id('ingredient'), 'body' => fn (array $s) => ['unit' => 'dona'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/ingredients/{id}' => ['params' => $id('ingredient'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/ingredients/{id}/link-categories' => ['params' => $id('ingredient'), 'body' => fn (array $s) => ['category_ids' => [$s['product']->category_id]], 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/ingredients/{id}/products' => ['params' => $id('ingredient'), 'body' => fn (array $s) => ['links' => [['product_id' => $s['tea_product']->id]]], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/ingredients/{id}/stop' => ['params' => $id('ingredient'), 'body' => $branch, 'ok' => $o(201, 201, 403)],
    'DELETE api/v1/owner/ingredients/{id}/stop' => ['params' => $id('ingredient2'), 'body' => $branch, 'ok' => $o(200, 200, 403)],
    // Wave A1 (tannarx kartasi): the owner's costing pages. The manager holds no costs.* permission by default and a
    // PIN session never reaches them, so the owner's calls prove the isolation
    'GET api/v1/owner/costing/ingredients' => ['ok' => $o(200, 403, 403)],
    'POST api/v1/owner/costing/ingredients' => ['body' => fn (array $s) => ['name' => 'Sabzi', 'base_unit' => 'kg'], 'ok' => $o(201, 403, 403)],
    'POST api/v1/owner/costing/ingredients/prices' => ['body' => fn (array $s) => ['prices' => [['ingredient_id' => $s['ingredient']->id, 'price' => '14000']]], 'ok' => $o(200, 403, 403)],
    'PATCH api/v1/owner/costing/ingredients/{id}' => ['params' => $id('ingredient'), 'body' => fn (array $s) => ['supplier_note' => 'Chorsu'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/costing/ingredients/{id}' => ['params' => $id('ingredient'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/costing/ingredients/{id}/price' => ['params' => $id('ingredient'), 'body' => fn (array $s) => ['price' => '14000'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/costing/ingredients/{id}/prices' => ['params' => $id('ingredient'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/costing/ingredients/{id}/restore' => ['params' => $id('ingredient'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/costing/menu' => ['body' => fn (array $s) => ['category_id' => $s['product']->category_id], 'filter' => true, 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/costing/targets' => ['body' => fn (array $s) => ['type' => 'variant'], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/costing/menu/what-if' => ['body' => fn (array $s) => ['prices' => [['ingredient_id' => $s['ingredient']->id, 'price' => '20000']]], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/costing/recipes/copy' => [
        'body' => fn (array $s) => ['from' => ['target' => 'product', 'id' => $s['tea_product']->id], 'to' => [['target' => 'product', 'id' => $s['product']->id]]],
        'ok' => $o(200, 403, 403),
    ],
    'POST api/v1/owner/costing/recipes/import-osh' => ['body' => fn (array $s) => ['product_id' => $s['plov_product']->id, 'expected_version' => 0, 'yield_quantity' => '8'], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/costing/recipes/import-osh/preview' => ['body' => fn (array $s) => ['product_id' => $s['plov_product']->id], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/costing/recipes/{target}/{id}' => ['params' => fn (array $s) => ['target' => 'product', 'id' => $s['tea_product']->id], 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/costing/recipes/{target}/{id}' => [
        'params' => fn (array $s) => ['target' => 'product', 'id' => $s['product']->id],
        'body' => fn (array $s) => ['expected_version' => 0, 'lines' => [['ingredient_id' => $s['ingredient']->id, 'quantity' => 100, 'unit' => 'g']]],
        'ok' => $o(200, 403, 403),
    ],
    'DELETE api/v1/owner/costing/recipes/{target}/{id}' => ['params' => fn (array $s) => ['target' => 'product', 'id' => $s['tea_product']->id], 'body' => fn (array $s) => ['expected_version' => 1], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/invoices' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/kds/expo-scope' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'expo_scope' => 'all'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/kds/targets' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/kds/targets/products' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'items' => [['product_id' => $s['product']->id, 'target_seconds' => 300]]], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/kitchen-station-routes' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/kitchen-station-routes' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'station_id' => $s['station']->id, 'product_ids' => [$s['tea_product']->id]], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/kitchen-station-routes/{id}' => ['params' => $id('station_route'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/kitchen-stations' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/kitchen-stations' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'name' => 'Salat'], 'ok' => $o(201, 403, 403)],
    'PATCH api/v1/owner/kitchen-stations/{id}' => ['params' => $id('station'), 'body' => fn (array $s) => ['target_seconds' => 200], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/kitchen-stations/{id}' => ['params' => $id('station2'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/meal-sets' => ['ok' => $o(200)],
    'POST api/v1/owner/meal-sets' => ['body' => fn (array $s) => ['product_id' => $s['meat_product']->id, 'parts' => [['variant_id' => $s['tea']->id]]], 'ok' => $o(201, 403, 403)],
    'PUT api/v1/owner/meal-sets/{id}' => ['params' => $id('meal_set'), 'body' => fn (array $s) => ['parts' => [['variant_id' => $s['variant']->id]]], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/meal-sets/{id}' => ['params' => $id('meal_set'), 'ok' => $o(200, 403, 403)],
    // A menu entered from photos (the world's reader is the fake one): menu.manage, so the owner alone
    'POST api/v1/owner/menu-imports' => ['ok' => $o(422, 403, 403)],
    'POST api/v1/owner/menu-imports/{id}/photos/{n}' => ['params' => fn (array $s) => ['id' => $s['menu_import']->id, 'n' => 1], 'ok' => $o(422, 403, 403)],
    'GET api/v1/owner/menu-imports/open' => ['ok' => $o(200, 403, 403)],
    'GET api/v1/owner/menu-imports/{id}' => ['params' => $id('menu_import'), 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/menu-imports/{id}' => ['params' => $id('menu_import'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/menu-imports/{id}/apply' => [
        'params' => $id('menu_import'),
        'body' => fn (array $s) => [
            'items' => [['key' => $s['menu_import']->photos()->where('n', 1)->value('id') . '-1', 'name' => 'Mastava', 'category_id' => $s['product']->category_id, 'variants' => [['name' => null, 'unit' => 'piece', 'price' => 28000]]]],
            'prices' => [['variant_id' => $s['variant']->id, 'price' => 21000, 'was' => (int) $s['variant']->fresh()->price]],
        ],
        'ok' => $o(200, 403, 403),
    ],
    'GET api/v1/owner/menu-imports/{id}/photos/{n}' => [
        // The file again: another route of this list may have deleted it, and no rollback brings a file back
        'params' => function (array $s) {
            \App\Domain\MenuPhoto\MenuImports::disk()->put("menu-imports/{$s['store']->id}/world-1.jpg", 'rasm');

            return ['id' => $s['menu_import']->id, 'n' => 1];
        },
        'ok' => $o(200, 403, 403),
    ],
    'DELETE api/v1/owner/menu-imports/{id}/photos/{n}' => ['params' => fn (array $s) => ['id' => $s['menu_import']->id, 'n' => 2], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/modifier-groups' => ['ok' => $o(200)],
    'POST api/v1/owner/modifier-groups' => ['body' => fn (array $s) => ['name' => 'Non', 'modifiers' => [['name' => 'Patir']]], 'ok' => $o(201, 403, 403)],
    'PUT api/v1/owner/modifier-groups/{id}' => ['params' => $id('modifier_group'), 'body' => fn (array $s) => ['name' => 'Sous', 'modifiers' => [['id' => $s['modifier']->id, 'name' => 'Achchiq']]], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/modifier-groups/{id}' => ['params' => $id('modifier_group'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/payments' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/payouts' => ['ok' => $o(200, 403, 403)],
    'POST api/v1/owner/payouts' => ['body' => fn (array $s) => ['amount' => 1000, 'card_number' => '8600000000000000'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/permissions' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/permissions' => ['body' => fn (array $s) => ['role' => 'waiter', 'permission' => 'orders.discount', 'allowed' => true], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/banquets/export' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/banquets/extras' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/owner/pos/banquets/extras' => ['body' => fn (array $s) => ['name' => 'Gul', 'price' => 100000, 'pricing' => 'per_event'], 'ok' => $o(201, 403, 403)],
    'PATCH api/v1/owner/pos/banquets/extras/{extra}' => ['params' => $id('banquet_extra', 'extra'), 'body' => fn (array $s) => ['price' => 900000], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/pos/banquets/extras/{extra}' => ['params' => $id('banquet_extra', 'extra'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/banquets/halls' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/pos/banquets/halls/{hall}/rates' => ['params' => $id('banquet_hall', 'hall'), 'body' => fn (array $s) => ['rates' => ['evening' => 6000000]], 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/banquets/ops-settings' => ['ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/pos/banquets/ops-settings' => ['body' => fn (array $s) => ['reserve_percent' => 5, 'osh' => ['persons_per_kg' => 8, 'ingredients' => [['name' => 'Guruch', 'unit' => 'kg', 'per_kg' => 1]], 'kazans' => [50], 'product_ids' => [$s['plov_product']->id]]], 'soft' => ['osh'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/banquets/packages' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/owner/pos/banquets/packages' => ['body' => fn (array $s) => ['name' => 'Premium', 'per_person_price' => 200000], 'ok' => $o(201, 403, 403)],
    'PATCH api/v1/owner/pos/banquets/packages/{package}' => ['params' => $id('banquet_package', 'package'), 'body' => fn (array $s) => ['per_person_price' => 160000], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/pos/banquets/packages/{package}' => ['params' => $id('banquet_package', 'package'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/banquets/payment-settings' => ['ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/pos/banquets/payment-settings' => ['body' => fn (array $s) => ['reminder_days' => [7, 1]], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/banquets/report' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/banquets/settings' => ['ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/pos/banquets/settings' => ['body' => fn (array $s) => ['hold_hours' => 48], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/format' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/pos/format' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'profile' => 'choyxona', 'modules' => ['tips' => true]], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/pos/format/template' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'profile' => 'choyxona', 'stations' => true, 'menu' => false], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/lan' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/pos/lan' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'hub_device_id' => $s['till']['device']->uuid, 'port' => 8787], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/pos/lan/rotate' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/qr-payments' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/qr-payments/unmatched' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/pos/qr-payments' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'providers' => ['click'], 'default_provider' => 'click'], 'ok' => $o(200, 403, 403)],
    // Wave M5 S3-d: the store's own signature mode; no id in the request
    'GET api/v1/owner/pos/sync-signing' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/pos/sync-signing' => ['body' => fn (array $s) => ['enforce' => true, 'confirm_unsigned' => true], 'ok' => $o(200, 403, 403)],
    // Wave M5 S4-b: a multipart upload (uncovered below); another store's till is 404 (PosSyncImportTest)
    'POST api/v1/owner/pos/sync/import' => ['ok' => $o(422, 422, 403)],
    'GET api/v1/owner/pos/service-charge-rules' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/pos/service-charge-rules' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'hall_id' => $s['hall']->id, 'large_group_min_guests' => 10, 'large_group_percent' => '15'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/pos/tips' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/tips/distributions' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/pos/tips/distributions' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'business_date' => '2026-06-10', 'participants' => [['staff_id' => $s['waiter']->id]]], 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/pos/tips/distributions/{uuid}/close' => ['params' => $uuid('tip_distribution'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/tips/entries' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'staff_id' => $s['waiter']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/tips/settings' => ['body' => $branch, 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/pos/tips/settings' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'mode' => 'personal'], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/pos/tips/{uuid}/corrections' => ['params' => $uuid('tip'), 'body' => fn (array $s) => ['amount' => '1500', 'mode' => 'personal', 'staff_id' => $s['waiter']->id, 'reason' => 'Xato'], 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/vouchers' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/vouchers/export' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/vouchers/report' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/pos/vouchers/{uuid}' => ['params' => $uuid('voucher'), 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/pos/vouchers/{uuid}/block' => ['params' => $uuid('voucher'), 'body' => fn (array $s) => ['reason' => 'Yo\'qoldi'], 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/pos/vouchers/{uuid}/unblock' => ['params' => $uuid('blocked_voucher'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/printers' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/printers' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'name' => 'Oshxona printer', 'purpose' => 'kitchen', 'connection' => 'lan', 'address' => '192.168.1.51', 'station_id' => $s['station']->id], 'ok' => $o(201, 403, 403)],
    'PATCH api/v1/owner/printers/{id}' => ['params' => $id('printer'), 'body' => fn (array $s) => ['purpose' => 'kitchen', 'station_id' => $s['station']->id], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/printers/{id}' => ['params' => $id('printer'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/product-brands' => ['body' => fn (array $s) => ['brand_id' => $s['brand']->id, 'product_ids' => [$s['product']->id]], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/products' => ['ok' => $o(200)],
    'POST api/v1/owner/products' => ['body' => fn (array $s) => ['name' => 'Yangi taom', 'category_id' => $s['product']->category_id, 'variants' => json_encode([['name' => 'Oddiy', 'price' => 10000]])], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/products/{id}' => [
        'params' => $id('product'),
        'body' => fn (array $s) => ['name' => 'Shashlik', 'category_id' => $s['product']->category_id, 'variants' => json_encode([['id' => $s['variant']->id, 'name' => 'Six', 'price' => 19000]])],
        'soft' => ['variants'], 'ok' => $o(200, 403, 403),
    ],
    'DELETE api/v1/owner/products/{id}' => ['params' => $id('meat_product'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/products/{id}/channel-prices' => ['params' => $id('product'), 'ok' => $o(200)],
    'PUT api/v1/owner/products/{id}/channel-prices' => ['params' => $id('product'), 'body' => fn (array $s) => ['prices' => [['channel' => 'pos_hall', 'product_variant_id' => $s['variant']->id, 'price' => 20000]]], 'ok' => $o(200, 403, 403)],
    'PATCH api/v1/owner/products/{id}/fiscal' => ['params' => $id('product'), 'body' => fn (array $s) => ['vat_rate' => 12, 'variants' => [['id' => $s['variant']->id, 'unit_label' => 'six']]], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/products/{id}/image' => ['params' => $id('product'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/products/{id}/modifier-groups' => ['params' => $id('tea_product'), 'body' => fn (array $s) => ['groups' => [['modifier_group_id' => $s['modifier_group']->id]]], 'ok' => $o(200, 403, 403)],
    'PATCH api/v1/owner/products/{id}/pos-service' => ['params' => $id('product'), 'body' => fn (array $s) => ['wait_minutes' => 15], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/reports/channel-revenue' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/channel-revenue/export' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    // Wave H: the nightly Telegram report (store-wide settings: settings.manage, so the owner alone) and the day report
    // T3 step 21 (agent B4): the store's link, QR code and own campaigns (store-wide; the world's manager is branch-bound)
    'GET api/v1/owner/marketing/link' => ['ok' => $o(200, 403, 403)],
    'GET api/v1/owner/marketing/link/qr' => ['body' => fn (array $s) => ['campaign_id' => $s['campaign']->id], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/marketing/campaigns' => ['ok' => $o(200, 403, 403)],
    'POST api/v1/owner/marketing/campaigns' => ['body' => fn (array $s) => ['name' => 'Yangi kampaniya', 'channel' => 'flyer'], 'ok' => $o(201, 403, 403)],
    'PATCH api/v1/owner/marketing/campaigns/{id}' => ['params' => $id('campaign'), 'body' => fn (array $s) => ['name' => 'Peshtaxta QR'], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/marketing/campaigns/{id}/deactivate' => ['params' => $id('campaign'), 'ok' => $o(200, 403, 403)],
    // T4 step 17 (B5): one campaign by day (store-wide, like the reads above)
    'GET api/v1/owner/marketing/campaigns/{id}/report' => ['params' => $id('campaign'), 'body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-10'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/reports/daily-settings' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/reports/daily-settings' => [
        'body' => fn (array $s) => ['enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners', 'branch_ids' => [$s['branch']->id]],
        'ok' => $o(200, 403, 403),
    ],
    'POST api/v1/owner/reports/daily-settings/test' => ['ok' => $o(200, 403, 403)],
    'GET api/v1/owner/reports/day' => ['body' => fn (array $s) => ['date' => '2026-06-05', 'branch_id' => $s['branch']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/day-story' => ['body' => fn (array $s) => ['date' => '2026-06-05', 'branch_id' => $s['branch']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/export' => ['body' => fn (array $s) => ['report' => 'sales', 'from' => '2026-06-01', 'to' => '2026-06-10', 'branch_id' => $s['branch']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/branches' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/cancellations' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/quality' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    // T4 step 14 (B2): the period's customers (a branch-bound manager: their own branch) and the store-wide cohort table (403)
    'GET api/v1/owner/reports/customers' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/cohorts' => ['ok' => $o(200, 403, 403)],
    // T4 step 16 (B4): store-wide reads of the store's own rollup rows; the manager of the world is bound to a branch (403)
    'GET api/v1/owner/reports/funnel' => ['body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-10'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/reports/menu-conversion' => ['body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-10'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/reports/hourly/export' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/hourly' => ['body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-10', 'branch_id' => $s['branch']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/accounting-export' => ['body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-10', 'branch_id' => $s['branch']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    // Wave A1: the profit report (costs.view: the owner only by default)
    'GET api/v1/owner/reports/profit' => ['body' => fn (array $s) => ['from' => '2026-06-01', 'to' => '2026-06-10', 'branch_id' => $s['branch']->id], 'filter' => true, 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/reports/kitchen-times' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'station_id' => $s['station']->id, 'from' => '2026-06-01', 'to' => '2026-06-10'], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/sales' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/reports/top-products' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/room-tariffs' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/room-tariffs' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'dining_table_id' => $s['room']->id, 'day_type' => 'weekend', 'price' => '400000'], 'ok' => $o(201, 403, 403)],
    'PUT api/v1/owner/room-tariffs/calendar' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'weekend_days' => [6, 7], 'holidays' => ['2026-09-01']], 'ok' => $o(200, 403, 403)],
    'PATCH api/v1/owner/room-tariffs/{id}' => ['params' => $id('room_tariff'), 'body' => fn (array $s) => ['price' => '350000'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/room-tariffs/{id}' => ['params' => $id('room_tariff'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/service-fees' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/service-fees' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'hall_id' => $s['hall']->id, 'service_charge_percent' => 12, 'place_fee_amount' => 0, 'place_fee_mode' => 'per_person'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/service-fees/halls/{id}' => ['params' => $id('hall'), 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/settings' => ['ok' => $o(200, 403, 403)],
    'POST api/v1/owner/settings' => ['body' => fn (array $s) => ['is_open' => true, 'description' => 'Yangilandi', 'payment_settings' => ['cash' => ['enabled' => true], 'delivery_enabled' => true, 'pickup_enabled' => true, 'delivery_fee' => 0]], 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/settings/upload' => ['ok' => $o(422, 403, 403)],
    'GET api/v1/owner/staff' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/owner/staff' => ['body' => fn (array $s) => ['name' => 'Yangi oshpaz', 'role' => 'cook', 'branch_id' => $s['branch']->id], 'ok' => $o(201, 201, 403)],
    'GET api/v1/owner/staff-pay/rules' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/staff-pay/rules' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'user_id' => $s['cook']->id, 'effective_from' => '2026-06-01', 'components' => [['type' => 'shift_rate', 'amount' => '90000']]], 'ok' => $o(201, 403, 403)],
    'PUT api/v1/owner/staff-pay/rules/{uuid}' => ['params' => $uuid('pay_rule'), 'body' => fn (array $s) => ['components' => [['type' => 'shift_rate', 'amount' => '110000']]], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/staff-pay/rules/{uuid}' => ['params' => $uuid('pay_rule'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/staff-pay/settings' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'period' => 'week'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/staff-pay/statements' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/staff-pay/statements' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'date' => '2026-04-15'], 'ok' => $o(201, 403, 403)],
    'GET api/v1/owner/staff-pay/statements/{uuid}' => ['params' => $uuid('statement'), 'ok' => $o(200, 200, 403)],
    'DELETE api/v1/owner/staff-pay/statements/{uuid}' => ['params' => $uuid('statement'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/staff-pay/statements/{uuid}/close' => ['params' => $uuid('statement'), 'ok' => $o(200, 403, 403)],
    'PUT api/v1/owner/staff-pay/statements/{uuid}/lines/{line}' => [
        'params' => fn (array $s) => ['uuid' => $s['statement']->uuid, 'line' => $s['statement_line']->uuid],
        'body' => fn (array $s) => ['adjustment' => '5000', 'reason' => 'Mukofot'],
        'ok' => $o(200, 403, 403),
    ],
    'POST api/v1/owner/staff-pay/statements/{uuid}/lines/{line}/pay' => [
        'params' => fn (array $s) => ['uuid' => $s['closed_statement']->uuid, 'line' => $s['closed_line']->uuid],
        'body' => fn (array $s) => ['method' => 'other'],
        'ok' => $o(200, 403, 403),
    ],
    'POST api/v1/owner/staff-pay/statements/{uuid}/recompute' => ['params' => $uuid('statement'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/staff-pay/statements/{uuid}/reopen' => ['params' => $uuid('closed_statement'), 'body' => fn (array $s) => ['reason' => 'Tuzatish'], 'ok' => $o(200, 403, 403)],
    'GET api/v1/owner/staff-pay/work-sessions' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'user_id' => $s['waiter']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/staff-pay/work-sessions' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'user_id' => $s['cook']->id, 'clock_in_at' => '2026-06-08T09:00:00+05:00', 'clock_out_at' => '2026-06-08T17:00:00+05:00', 'reason' => 'Unutdi'],
        'ok' => $o(201, 403, 403),
    ],
    'PUT api/v1/owner/staff-pay/work-sessions/{uuid}' => ['params' => $uuid('work_session'), 'body' => fn (array $s) => ['clock_in_at' => '2026-06-09T09:30:00+05:00', 'clock_out_at' => '2026-06-09T18:00:00+05:00', 'reason' => 'Tuzatish'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/owner/staff-pay/work-sessions/{uuid}' => ['params' => $uuid('work_session'), 'body' => fn (array $s) => ['reason' => 'Xato'], 'ok' => $o(200, 403, 403)],
    'PATCH api/v1/owner/staff/{id}' => ['params' => $id('cook'), 'body' => fn (array $s) => ['name' => 'Oshpaz'], 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/staff/{id}/pin' => ['params' => $id('cook'), 'body' => fn (array $s) => ['pin' => '7351'], 'ok' => $o(200, 200, 403)],
    'DELETE api/v1/owner/staff/{id}/pin' => ['params' => $id('cashier'), 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/staff/{id}/role' => ['params' => $id('cook'), 'body' => fn (array $s) => ['role' => 'waiter', 'branch_id' => $s['branch']->id], 'ok' => $o(200, 403, 403)],
    // Wave A2 (ombor daftari): the stock pages. The owner and the manager hold stock.view and stock.manage by default; a
    // cashier only by the owner's grant; a PIN session never reaches them
    'GET api/v1/owner/stock/balances' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/stock/movements' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'ingredient_id' => $s['ingredient']->id], 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/stock/purchases' => ['body' => $period, 'ok' => $o(200, 200, 403)],
    // A receipt from a photo of its paper (the world's reader is the fake one): stock.manage, as a receipt by hand
    'POST api/v1/owner/stock/imports' => ['ok' => $o(422, 422, 403), 'not_ref' => ['cash_movement_uuid' => 'without the files no request comes as far as the expense: StockImportTest sends them']],
    'GET api/v1/owner/stock/imports/open' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/stock/imports/{id}' => ['params' => $id('stock_import'), 'ok' => $o(200, 200, 403)],
    // The world's is the manager's: nobody else throws it away
    'DELETE api/v1/owner/stock/imports/{id}' => ['params' => $id('stock_import'), 'ok' => $o(403, 200, 403)],
    'POST api/v1/owner/stock/imports/{id}/apply' => [
        'params' => $id('stock_import'),
        'body' => fn (array $s) => ['lines' => [
            ['key' => $s['stock_import']->photos()->where('n', 1)->value('id') . '-1', 'ingredient_id' => $s['ingredient']->id, 'quantity' => '7', 'unit' => 'kg', 'amount' => '63000'],
            ['key' => $s['stock_import']->photos()->where('n', 2)->value('id') . '-1', 'new' => ['name' => 'Shakar', 'base_unit' => 'kg', 'unit' => 'kg'], 'quantity' => '2', 'unit' => 'kg', 'amount' => '30000'],
        ]],
        'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/owner/stock/imports/{id}/photos/{n}' => [
        // The file again: as the menu's above
        'params' => function (array $s) {
            \App\Domain\StockPhoto\StockImports::disk()->put("stock-imports/{$s['store']->id}/world-1.jpg", 'rasm');

            return ['id' => $s['stock_import']->id, 'n' => 1];
        },
        'ok' => $o(200, 200, 403),
    ],
    'POST api/v1/owner/stock/imports/{id}/photos/{n}' => ['params' => fn (array $s) => ['id' => $s['stock_import']->id, 'n' => 1], 'ok' => $o(422, 422, 403)],
    'DELETE api/v1/owner/stock/imports/{id}/photos/{n}' => ['params' => fn (array $s) => ['id' => $s['stock_import']->id, 'n' => 2], 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/stock/receipts' => ['body' => $period, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/stock/receipts' => [
        'body' => fn (array $s) => [
            'branch_id' => $s['branch']->id, 'idempotency_key' => '0d9c7b5e-6a1f-4c3b-9e2d-5f8a7b6c4d3e', 'confirm' => true, 'cash_movement_uuid' => $s['purchase']->uuid,
            'lines' => [['ingredient_id' => $s['ingredient']->id, 'quantity' => '2', 'unit' => 'kg', 'amount' => '30000']],
        ],
        'ok' => $o(201, 201, 403),
    ],
    'GET api/v1/owner/stock/receipts/{uuid}' => ['params' => $uuid('stock_receipt'), 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/stock/receipts/{uuid}/void' => ['params' => $uuid('stock_receipt'), 'body' => fn (array $s) => ['reason' => 'Xato kiritilgan'], 'ok' => $o(200, 200, 403)],
    // Wave A3 (nazorat): counts, write-offs, thresholds and their reports. The world's count is an open draft with one
    // line, so the approver's calls answer 409 count_changed and a second count 409 count_open (listed in `uncovered`: another
    // store's count in the state they need is 404 in StockControlPermissionsTest)
    'GET api/v1/owner/stock/counts' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/stock/counts' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'idempotency_key' => '5b1e9d7c-3a2f-4e6b-8c1d-7f9a0b2c4d6e'], 'ok' => $o(409, 409, 403)],
    'GET api/v1/owner/stock/counts/{uuid}' => ['params' => $uuid('stock_count'), 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/stock/counts/{uuid}/lines' => [
        'params' => $uuid('stock_count'),
        'body' => fn (array $s) => ['lines' => [['ingredient_id' => $s['ingredient']->id, 'quantity' => '3', 'unit' => 'kg']]],
        // The world's count was opened by the owner: only the opener and the owner type its lines (A3 security
        // review B1), so the manager is answered 403 not_own_draft
        'ok' => $o(200, 403, 403),
    ],
    'POST api/v1/owner/stock/counts/{uuid}/submit' => ['params' => $uuid('stock_count'), 'ok' => $o(200, 403, 403)],
    'POST api/v1/owner/stock/counts/{uuid}/cancel' => ['params' => $uuid('stock_count'), 'body' => fn (array $s) => ['reason' => 'Xato ochilgan'], 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/stock/counts/{uuid}/reopen' => ['params' => $uuid('stock_count'), 'body' => fn (array $s) => ['reason' => 'Qayta sanang'], 'ok' => $o(409, 409, 403)],
    'GET api/v1/owner/stock/counts/{uuid}/review' => ['params' => $uuid('stock_count'), 'ok' => $o(409, 409, 403)],
    'POST api/v1/owner/stock/counts/{uuid}/post' => ['params' => $uuid('stock_count'), 'ok' => $o(409, 409, 403)],
    'GET api/v1/owner/stock/counts/{uuid}/variance' => ['params' => $uuid('stock_count'), 'ok' => $o(409, 409, 403)],
    'GET api/v1/owner/stock/writeoffs' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'POST api/v1/owner/stock/writeoffs' => [
        'body' => fn (array $s) => [
            'branch_id' => $s['branch']->id, 'idempotency_key' => '8c4f2a6e-1d3b-4a5c-9e7f-2b4d6f8a0c1e', 'reason' => 'spoiled', 'confirm' => true,
            'lines' => [['ingredient_id' => $s['ingredient']->id, 'quantity' => '1', 'unit' => 'kg']],
        ],
        'ok' => $o(201, 201, 403),
    ],
    'POST api/v1/owner/stock/writeoffs/{uuid}/void' => ['params' => $uuid('stock_writeoff'), 'body' => fn (array $s) => ['reason' => 'Xato kiritilgan'], 'ok' => $o(200, 200, 403)],
    'PUT api/v1/owner/stock/thresholds' => [
        'body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'items' => [['ingredient_id' => $s['ingredient']->id, 'min_quantity' => '5', 'unit' => 'kg']]],
        'ok' => $o(200, 200, 403),
    ],
    'GET api/v1/owner/stock/waste' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/stock/no-recipe' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/stop-list' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'POST api/v1/owner/stop-list' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'type' => 'variant', 'id' => $s['tea']->id], 'ok' => $o(201, 201, 403)],
    'DELETE api/v1/owner/stop-list/{id}' => ['params' => $id('stop_entry'), 'ok' => $o(200, 200, 403)],
    'GET api/v1/owner/subscription' => ['ok' => $o(200, 403, 403)],
    'GET api/v1/owner/waitlist' => ['body' => $period, 'filter' => true, 'ok' => $o(200, 200, 403)],
];

$rest = [
    'GET api/v1/couriers' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/orders/{uuid}/assign-courier' => ['params' => $uuid('delivery_order'), 'body' => fn (array $s) => ['courier_id' => $s['courier']->id], 'ok' => $o(200, 200, 403)],
    'POST api/v1/orders/{uuid}/complete' => ['params' => $uuid('courier_order'), 'ok' => $o(403, 403, 403)],
    'POST api/v1/orders/{uuid}/status' => ['params' => $uuid('online_order'), 'body' => fn (array $s) => ['status' => 'accepted'], 'ok' => $o(200, 200, 403)],
    'POST api/v1/reports/export' => ['body' => fn (array $s) => ['timeframe' => 'today'], 'ok' => $o(200, 200, 403)],
    'GET api/v1/staff/kitchen/tickets' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'GET api/v1/staff/orders' => ['body' => $branch, 'filter' => true, 'ok' => $o(200)],
    'GET api/v1/staff/orders/{uuid}' => ['params' => $uuid('order'), 'ok' => $o(200)],
    'POST api/v1/staff/orders/{uuid}/assembled' => ['params' => $uuid('order'), 'ok' => $o(422, 422, 403)],
    'POST api/v1/staff/orders/{uuid}/items/{item}/ready' => ['params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'item' => $s['item']->id], 'ok' => $o(200, 200, 403)],
    'POST api/v1/staff/orders/{uuid}/items/{item}/recall' => ['params' => fn (array $s) => ['uuid' => $s['order']->uuid, 'item' => $s['item']->id], 'ok' => $o(200, 200, 403)],
    'POST api/v1/staff/orders/{uuid}/cash-refunded' => ['params' => $uuid('refund_order'), 'ok' => $o(409, 409, 403)],
    'POST api/v1/staff/orders/{uuid}/status' => ['params' => $uuid('online_order'), 'body' => fn (array $s) => ['status' => 'accepted'], 'ok' => $o(200)],
    'GET api/v1/devices' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/devices' => ['body' => fn (array $s) => ['type' => 'partner_mobile', 'name' => 'Telefon', 'platform' => 'android'], 'ok' => $o(201, 201, 403)],
    'DELETE api/v1/devices/{uuid}' => ['params' => fn (array $s) => ['uuid' => $s['phone']->uuid], 'ok' => $o(200, 404, 403)],
    'PUT api/v1/devices/{uuid}/push-token' => ['params' => fn (array $s) => ['uuid' => $s['phone']->uuid], 'body' => fn (array $s) => ['push_token' => 'tenancy-push-token'], 'ok' => $o(200, 404, 403)],
    'DELETE api/v1/devices/{uuid}/push-token' => ['params' => fn (array $s) => ['uuid' => $s['phone']->uuid], 'ok' => $o(200, 404, 403)],
    'POST api/v1/devices/{uuid}/staff-session' => [
        'params' => fn (array $s) => ['uuid' => $s['till']['device']->uuid],
        'body' => fn (array $s) => ['user_id' => $s['manager']->id, 'pin' => '5926'],
        'ok' => ['device' => 200],
    ],
    'DELETE api/v1/devices/{uuid}/staff-session' => ['params' => fn (array $s) => ['uuid' => $s['till']['device']->uuid], 'ok' => ['device' => 200]],
    'GET api/v1/terminal' => ['ok' => ['device' => 200]],
    'DELETE api/v1/terminal' => ['ok' => ['device' => 200]],
    'GET api/v1/terminal/staff' => ['ok' => ['device' => 200]],
    // M5 S3: the till's own queue signing key (no ids in the request: the token's device only)
    'POST api/v1/terminal/sync-key' => ['ok' => ['device' => 200]],
    // The staff side of complaints: the store's list and the owner's (or branch manager's) reply
    'GET api/v1/complaints' => ['ok' => $o(200)],
    'POST api/v1/complaints/{id}/reply' => ['params' => $id('complaint'), 'body' => fn (array $s) => ['reply' => 'Uzr so\'raymiz'], 'ok' => $o(200, 200, 403)],
    // The customer's own cancel: a member of staff is refused for the store's own order too (the order is not theirs)
    'POST api/v1/orders/{uuid}/cancel' => ['params' => $uuid('online_order'), 'body' => fn (array $s) => ['reason' => 'customer_request'], 'ok' => $o(403)],
];

$notTenant = [
    'api/v1/admin/*' => 'RIZQIM team: the separate auth:admin guard, no store, staff or terminal token passes it (routes/api_admin.php)',
    'POST api/v1/admin/auth/login' => 'admin sign-in step before the admin guard: no tenant data',
    'POST api/v1/admin/auth/2fa/setup' => 'admin sign-in step before the admin guard: no tenant data',
    'POST api/v1/admin/auth/2fa/confirm' => 'admin sign-in step before the admin guard: no tenant data',
    'POST api/v1/admin/auth/2fa/verify' => 'admin sign-in step before the admin guard: no tenant data',
    'POST api/v1/admin/auth/invite/accept' => 'admin sign-in step before the admin guard: no tenant data',
    'POST api/v1/devices/pair' => 'unauthenticated: the one-time pairing code is the credential and names its own store',
    'GET api/v1/pos/releases' => 'public manifest of POS app releases (M5 S5): platform-wide, no store data, no auth',
    'GET /' => 'web root',
    'GET up' => 'health probe',
    'GET health' => 'health probe',
    'GET api/v1/health' => 'health probe',
    'GET api/v1/realtime' => 'realtime status, no store data',
    'GET sanctum/csrf-cookie' => 'Sanctum CSRF cookie',
    'GET docs/api' => 'API docs (AuthorizeApiDocs)',
    'GET docs/api.json' => 'API docs (AuthorizeApiDocs)',
    'GET storage/{path}' => 'local disk files: Laravel ServeFile requires a valid signature (M4_DESIGN section 2)',
    'PUT storage/{path}' => 'local disk files: Laravel ServeFile requires a valid signature (M4_DESIGN section 2)',
    'GET api/broadcasting/auth' => 'realtime channel auth, checked per channel in routes/channels.php (M4_DESIGN section 2)',
    'POST api/broadcasting/auth' => 'realtime channel auth, checked per channel in routes/channels.php (M4_DESIGN section 2)',
    'POST api/v1/payments/click/webhook' => 'provider webhook: signed with the order\'s own merchant key, no ambient tenant',
    'POST api/v1/payments/payme/webhook' => 'provider webhook: signed with the platform or store cashbox key, no ambient tenant',
    'POST api/v1/payments/paylov/webhook' => 'provider webhook (wave P): Basic Auth of the account the order is paid into (platform or store), no ambient tenant',
    'POST api/v1/telegram/webhook' => 'Telegram webhook: secret token, staff of the order\'s store checked per callback',
    'POST api/v1/auth/phone/select-account' => 'sign-in',
    'POST api/v1/auth/phone/send-code' => 'sign-in',
    'POST api/v1/auth/phone/verify' => 'sign-in',
    'POST api/v1/auth/refresh' => 'sign-in: the refresh token names its user',
    // Phase 9 (C0-F): the customer mobile app (routes/api_customer.php). A customer is bound to no store
    'GET api/v1/app/config' => 'customer app: public configuration (switch, release gate, links), no token, no store data',
    'POST api/v1/auth/phone/approval' => 'customer app sign-in: the one-time approval token in the body names its own customer account',
    'POST api/v1/auth/phone/approval/decline' => 'customer app sign-in: the one-time approval token in the body names its own customer account',
    'POST api/v1/auth/phone/claim' => 'customer app sign-in: the one-time claim token in the body names its own customer account',
    'GET api/v1/me/sign-in-notice' => 'customer: the caller\'s own sign-in notices (sign_in_notices has no store; user_id check)',
    'POST api/v1/me/sign-in-notice/{id}/answer' => 'customer: the caller\'s own sign-in notice (user_id check, 404 otherwise) and own sessions',
    'POST api/v1/me/phone-change' => 'customer: the caller\'s own phone',
    'POST api/v1/me/phone-change/prove' => 'customer: the caller\'s own phone change (the change token names its caller)',
    'POST api/v1/me/phone-change/finish' => 'customer: the caller\'s own phone change (the change token names its caller)',
    // Phase 9 (C0-S3): account deletion, the caller's own account (Mini App and mobile app); a customer is bound to no store
    'GET api/v1/me/deletion' => 'customer: the state of the caller\'s own deletion request',
    'POST api/v1/me/deletion/code' => 'customer: an SMS code to the caller\'s own proved phone',
    'POST api/v1/me/deletion' => 'customer: asks for the caller\'s own account to be deleted (the order reads span every store on purpose: TenantRls::asApp)',
    'POST api/v1/me/deletion/cancel' => 'customer: takes the caller\'s own request back',
    'GET api/v1/checkout/attempts/{key}' => 'customer: what became of the caller\'s own POST /orders with this Idempotency-Key (keys are per caller: another caller\'s key is 404)',
    'POST api/v1/auth/telegram' => 'sign-in',
    'POST api/v1/auth/logout' => 'the caller\'s own token',
    'POST api/v1/auth/logout-all' => 'the caller\'s own tokens',
    'GET api/v1/user' => 'the caller\'s own profile',
    'POST api/v1/user/profile' => 'the caller\'s own profile',
    'GET api/v1/me/permissions' => 'the caller\'s own permissions',
    'GET api/v1/me/notification-preferences' => 'user-owned (RevisionMap USER)',
    'PUT api/v1/me/notification-preferences' => 'user-owned (RevisionMap USER)',
    'POST api/v1/phone/send-code' => 'the caller\'s own phone',
    'POST api/v1/phone/verify-code' => 'the caller\'s own phone',
    'GET api/v1/addresses' => 'customer: user-owned addresses',
    'POST api/v1/addresses' => 'customer: user-owned addresses',
    'PUT api/v1/addresses/{id}' => 'customer: user-owned addresses (AddressController user_id check)',
    'DELETE api/v1/addresses/{id}' => 'customer: user-owned addresses (AddressController user_id check)',
    'GET api/v1/catalog' => 'marketplace: public by store',
    'GET api/v1/catalog/availability' => 'marketplace: public by store',
    'GET api/v1/stores' => 'marketplace: public by store',
    'GET api/v1/area-demand' => 'customer: the caller\'s own "tell me when a store opens here" request (area_demand_requests has no store; user_id check)',
    'POST api/v1/area-demand' => 'customer: the caller\'s own request, platform table area_demand_requests (no store_id); reads the public store list only',
    'DELETE api/v1/area-demand' => 'customer: cancels the caller\'s own request (user_id check)',
    'GET api/v1/stores/{store}/zones' => 'marketplace: public delivery zones of a store',
    'GET api/v1/stores/{store}/branches/{branch}/pickup-slots' => 'marketplace: public pickup slots of a store',
    'GET api/v1/delivery/quote' => 'marketplace: public delivery quote',
    'GET api/v1/locations' => 'platform reference data',
    'GET api/v1/features' => 'platform feature flags',
    'GET api/v1/geocode/reverse' => 'platform geocoder',
    'GET api/v1/geocode/search' => 'platform geocoder',
    'POST api/v1/store-applications' => 'public store application form',
    'POST api/v1/promo/validate' => 'customer checkout: PromoCodeService::isValidForStore',
    'GET api/v1/orders' => 'customer and courier order lists (also scanned for B by ListLeakTest)',
    'POST api/v1/orders' => 'customer checkout: CreateOrderAction checks store, branch and variants',
    'POST api/v1/orders/preview' => 'customer checkout: the total preview, the same CreateOrderAction checks, nothing written (CheckoutPreviewTest)',
    'POST api/v1/orders/{uuid}/payment-link' => 'customer: the payment link of the caller\'s own order only (user_id), 404 otherwise (Checkout/OrderPaymentLinkTest)',
    'GET api/v1/orders/{uuid}/tracking' => 'customer: the courier of the caller\'s own order only (user_id), 404 otherwise (Courier/TrackingContractTest)',
    'POST api/v1/courier/locations' => 'a courier\'s phone, no session: store, courier and shift come from the signed ingest token alone, never from the body; no tenant table is read or written (Courier/TrackingContractTest)',
    'GET api/v1/fleet/courier/me' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'POST api/v1/fleet/courier/shift/start' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'POST api/v1/fleet/courier/shift/end' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'GET api/v1/fleet/courier/deliveries' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'GET api/v1/fleet/courier/deliveries/{uuid}' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'POST api/v1/fleet/courier/deliveries/{uuid}/accept' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'POST api/v1/fleet/courier/deliveries/{uuid}/decline' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'GET api/v1/fleet/courier/earnings' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), their own rows of the platform\'s book, by the id of the account (Fleet/FleetWallTest, Fleet/FleetEarningsTest)',
    'POST api/v1/fleet/courier/sync' => 'a RIZQIM courier, of no store: closed from the first moment (TenantContext::closed), each delivery read in its own store found among the caller\'s own (Fleet/FleetWallTest, Fleet/FleetDeliveriesTest)',
    'POST api/v1/telegram/agents/webhook' => 'the bot of RIZQIM\'s field agents: Telegram\'s own secret, no store is read',
    'POST api/v1/agents/session' => 'a RIZQIM field agent signs in with their own bot\'s signed launch: closed from the first moment, no store is read (Agents/AgentWallTest)',
    'GET api/v1/agents/me' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'GET api/v1/agents/today' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'GET api/v1/agents/pay' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own pay by the id of the agent, by place and never by order (Agents/AgentWallTest)',
    'POST api/v1/agents/pay/disputes' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), a message about their own pay, 404 for a place they never held (Agents/AgentWallTest)',
    'GET api/v1/agents/places' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'GET api/v1/agents/similar' => 'a RIZQIM field agent, of no store: of a restaurant only its name, address and that it is RIZQIM\'s (the shape AgentShapes::SIMILAR)',
    'GET api/v1/agents/geocode/reverse' => 'an address of a map point for a RIZQIM field agent: no store is read',
    'GET api/v1/agents/places/{uuid}' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'PUT api/v1/agents/places/{uuid}' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/photo' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'GET api/v1/agents/places/{uuid}/photo/{kind}' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/submit' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/give-up' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/contacted' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/pos-wanted' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/consent/send' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/consent' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/checks' => 'a RIZQIM field agent, of no store: closed from the first moment (TenantContext::closed), their own places by the id of the agent, 404 otherwise (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/test-order' => 'a RIZQIM field agent: the store of their own approved place alone, found by the place (Agents/AgentWallTest)',
    'POST api/v1/agents/places/{uuid}/open' => 'a RIZQIM field agent: the store of their own approved place alone, found by the place (Agents/AgentWallTest)',
    'GET api/v1/notifications' => 'user-owned notifications (also scanned for B by ListLeakTest)',
    'POST api/v1/notifications/read' => 'user-owned notifications',
    'POST api/v1/complaints' => 'customer: H2, agent F (ComplaintController)',
    'POST api/v1/complaints/{id}/escalate' => 'customer: H2, agent F (ComplaintController)',
    'POST api/v1/stores/{id}/rate' => 'customer: H1, agent F (StoreRatingController)',
    'POST api/v1/landing/visits' => 'rizqim.uz page-visit beacon, no token: only raises a daily counter of landing_daily_visits (no store_id, no personal data); answers 204 always',
    'POST api/v1/client-errors' => 'any app, signed in or not: writes only the platform journals client_error_groups / client_error_reports, which no store reads (ClientErrorIngestor); the store is the token user\'s own, never from the body',
    'POST api/v1/pos/client-errors' => 'a terminal\'s own error reports (auth:device): writes only client_error_groups / client_error_reports with the terminal\'s own store and id; no tenant table is read or written',
    'POST api/v1/analytics/events' => "customer: the caller's own Mini App events about any store; writes only analytics_events (no store reads it) and order_placed resolves the caller's own orders only (EventIngestor)",
];

/*
 * Phase 7, K1 (docs/PHASE7_PLAN.md 7.2, 7.3): the courier app's routes (/courier/*) and the staff's side of it
 * (/dispatch/*). Both stores of the world have `courier_app` (TenancyWorld). The courier's routes (K1-S1) are proved by
 * the owner standing in as a courier on a phone of their own, with an open shift and an offer.
 *
 * The staff's routes (K1-S2): the owner and the branch's manager on an offered delivery, one on its way, one that
 * failed, the owner's own open shift and an open issue. The cashier holds neither orders.assign_courier nor orders.cancel.
 */
$delivery = fn (array $s) => ['uuid' => $s['delivery']->uuid];
$issue = fn (array $s) => ['uuid' => \Illuminate\Support\Facades\DB::table('courier_sync_issues')->where('store_id', $s['store']->id)->value('uuid')];
$courier = [
    'GET api/v1/courier/me' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/courier/shift/start' => ['body' => fn (array $s) => ['device_uuid' => $s['phone']->uuid], 'ok' => $o(200, 403, 403)],
    'POST api/v1/courier/shift/end' => ['ok' => $o(200, 404, 403)],
    'GET api/v1/courier/deliveries' => ['ok' => $o(200, 200, 403)],
    'GET api/v1/courier/deliveries/{uuid}' => ['params' => $delivery, 'ok' => $o(200, 404, 403)],
    'POST api/v1/courier/deliveries/{uuid}/accept' => ['params' => $delivery, 'ok' => $o(200, 404, 403)],
    'POST api/v1/courier/deliveries/{uuid}/decline' => ['params' => $delivery, 'body' => fn (array $s) => ['reason' => 'too_far'], 'ok' => $o(200, 404, 403)],
    'POST api/v1/courier/sync' => [
        'body' => fn (array $s) => ['device_uuid' => $s['phone']->uuid, 'sent_at' => '2026-06-10T07:00:00Z', 'ops' => [[
            'op_id' => '0198c0de-4444-7000-8000-000000000001', 'seq' => 1, 'type' => 'picked_up', 'delivery_uuid' => $s['delivery']->uuid,
            'occurred_at' => '2026-06-10T06:59:00Z', 'offline' => false, 'payload' => [],
        ]]],
        'ok' => $o(200, 403, 403),
        'refused' => fn (array $json) => ($json['data']['results'][0]['status'] ?? null) === 'rejected' && $json['data']['results'][0]['reason'] === 'not_assigned',
        'not_ref' => ['op_id' => 'the id the phone gave its own action, unique per store (courier_ops)'],
    ],
    // K2-S4
    'GET api/v1/courier/earnings' => ['ok' => $o(200, 200, 403)],
];
$courier = array_map(fn (array $entry) => $entry + ['phone' => true], $courier);
$away = fn (array $s) => ['uuid' => $s['away_delivery']->uuid];
$failed = fn (array $s) => ['uuid' => $s['failed_delivery']->uuid];
$dispatch = [
    'GET api/v1/dispatch/couriers/live' => [],
    'POST api/v1/dispatch/couriers/{id}/shift/end' => ['params' => fn (array $s) => ['id' => $s['owner']->id]],
    'GET api/v1/dispatch/deliveries' => ['body' => fn (array $s) => ['branch_id' => $s['branch']->id, 'order_uuid' => $s['offer_order']->uuid], 'filter' => true],
    'POST api/v1/dispatch/deliveries/{uuid}/reassign' => ['params' => $delivery, 'body' => fn (array $s) => ['courier_id' => $s['courier']->id]],
    'POST api/v1/dispatch/deliveries/{uuid}/pickup' => ['params' => $delivery],
    'POST api/v1/dispatch/deliveries/{uuid}/release' => ['params' => $delivery],
    'POST api/v1/dispatch/deliveries/{uuid}/override-confirm' => ['params' => $away, 'body' => fn (array $s) => ['reason' => 'Mijoz kodni topa olmadi']],
    'POST api/v1/dispatch/deliveries/{uuid}/returned' => ['params' => $failed, 'body' => fn (array $s) => ['result' => 'received']],
    'POST api/v1/dispatch/deliveries/{uuid}/resolve-failure' => ['params' => $failed, 'body' => fn (array $s) => ['decision' => 'retry']],
    'GET api/v1/dispatch/issues' => [],
    'POST api/v1/dispatch/issues/{uuid}/resolve' => ['params' => $issue, 'body' => fn (array $s) => ['decision' => 'dismiss']],
    'GET api/v1/dispatch/settings' => ['ok' => $o(200, 403, 403)],
    'PUT api/v1/dispatch/settings' => ['body' => fn (array $s) => ['fail_wait_s' => 300], 'ok' => $o(200, 403, 403)],
];
$dispatch = array_map(fn (array $entry) => $entry + ['ok' => $o(200, 200, 403)], $dispatch);

/*
 * Phase 7, K2-S0 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash, by the staff (K2-S3) and through the open shift of the world's
 * till (K2-S3T). The cashier holds pos.cash_in_out, not courier_cash.manage; a courier's limit is the owner's.
 */
$cashOf = fn (array $s) => ['courier_id' => $s['courier']->id];
$counted = fn (array $s) => ['counted_amount' => '1000', 'note' => 'Kassaga topshirdi'];
$paidOut = fn (array $s) => ['amount' => '1000', 'note' => 'Yetkazish haqi'];
$owed = fn (array $s) => ['courier_id' => $s['owed_courier']->id];
$courierCash = [
    'GET api/v1/courier/cash' => ['phone' => true, 'ok' => $o(200, 200, 403)],
    'GET api/v1/dispatch/earnings' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/dispatch/earnings/{courier_id}/paid' => ['params' => $cashOf, 'body' => fn (array $s) => ['from' => now('Asia/Tashkent')->toDateString(), 'to' => now('Asia/Tashkent')->toDateString(), 'amount' => '7000'], 'ok' => $o(200, 200, 403)],
    'POST api/v1/dispatch/earnings/{courier_id}/unpaid' => ['params' => $cashOf, 'body' => fn (array $s) => ['paid_at' => '2026-06-01T07:00:00Z', 'amount' => '3000', 'reason' => "Boshqa kuryer o'rniga"], 'ok' => $o(200, 200, 403)],
    'GET api/v1/dispatch/cash' => ['ok' => $o(200, 200, 403)],
    'GET api/v1/dispatch/cash/{courier_id}/entries' => ['params' => $cashOf, 'ok' => $o(200, 200, 403)],
    'PUT api/v1/dispatch/cash/{courier_id}/limit' => ['params' => $cashOf, 'body' => fn (array $s) => ['cash_limit' => '200000'], 'ok' => $o(200, 403, 403)],
    'POST api/v1/dispatch/cash/{courier_id}/receive' => ['params' => $cashOf, 'body' => $counted, 'ok' => $o(200, 200, 403)],
    'POST api/v1/dispatch/cash/{courier_id}/payout' => ['params' => $owed, 'body' => $paidOut, 'ok' => $o(200, 200, 403)],
    'POST api/v1/dispatch/cash/{courier_id}/non-cash' => ['params' => $cashOf, 'body' => fn (array $s) => ['order_uuid' => $s['cash_order']->uuid, 'note' => "Kartaga o'tkazgan"], 'ok' => $o(200, 200, 403)],
    'POST api/v1/dispatch/cash/{courier_id}/shortage' => ['params' => $cashOf, 'body' => fn (array $s) => ['amount' => '1000', 'reason' => 'Kamomad'], 'ok' => $o(200, 200, 403)],
    'POST api/v1/dispatch/cash/{courier_id}/charge' => ['params' => $cashOf, 'body' => fn (array $s) => ['amount' => '1000', 'reason' => "Taom yo'qoldi", 'order_uuid' => $s['courier_order']->uuid], 'ok' => $o(200, 200, 403)],
    'GET api/v1/pos/courier-cash' => ['ok' => $o(200)],
    'POST api/v1/pos/courier-cash/{courier_id}/receive' => ['params' => $cashOf, 'body' => fn (array $s) => $counted($s) + ['shift_uuid' => $s['shift']->uuid], 'ok' => $o(200)],
    'POST api/v1/pos/courier-cash/{courier_id}/payout' => ['params' => $owed, 'body' => fn (array $s) => $paidOut($s) + ['shift_uuid' => $s['shift']->uuid], 'ok' => $o(200)],
    'GET api/v1/pos/shifts/{uuid}/courier-cash' => ['params' => fn (array $s) => ['uuid' => $s['shift']->uuid], 'ok' => $o(200)],
];

/*
 * Phase 8, H0 and H1 (docs/PHASE8_PLAN.md 6.2): the partner's mobile app: the alarm of a new order, and the app's own
 * order routes. Both stores of the world have `partner_app` (TenancyWorld), one alert of a paid order and one ring of it
 * on the owner's phone.
 */
$alert = fn (array $s) => ['id' => \Illuminate\Support\Facades\DB::table('order_alerts')->where('store_id', $s['store']->id)->value('id')];
$phone = fn (array $s) => ['device_uuid' => $s['partner_phone']->uuid];
$partnerApp = [
    'GET api/v1/staff/alerts' => ['body' => $branch, 'filter' => true, 'ok' => $o(200, 200, 403)],
    'POST api/v1/staff/alerts/{id}/ack' => ['params' => $alert, 'ok' => $o(200, 200, 403)],
    // The phone is the owner's: 403 device_mismatch for the manager
    'POST api/v1/staff/alerts/{id}/mute' => ['params' => $alert, 'body' => $phone, 'ok' => $o(200, 403, 403)],
    'POST api/v1/staff/alerts/test' => ['ok' => $o(200, 200, 403)],
    'POST api/v1/staff/alerts/test/confirm' => ['body' => $phone, 'ok' => $o(200, 403, 403)],
    'POST api/v1/staff/alerts/receipts' => [
        'body' => fn (array $s) => $phone($s) + ['channel_enabled' => true, 'items' => [[
            'alert_id' => $alert($s)['id'], 'seq' => 1, 'received_at' => '2026-06-10T10:00:00.000Z', 'clock' => 'phone', 'shown' => true, 'priority' => 'high', 'dnd' => false,
        ]]],
        // An item of an alert this phone was never rung with is skipped, the answer is 200 all the same
        'soft' => ['items'], 'ok' => $o(200, 403, 403),
    ],
    'POST api/v1/pos/order-alerts/{order_uuid}/ack' => ['params' => fn (array $s) => ['order_uuid' => $s['delivery_order']->uuid], 'ok' => $o(200)],
    'GET api/v1/me/order-alert-subscriptions' => ['ok' => $o(200, 200, 403)],
    'PUT api/v1/me/order-alert-subscriptions' => ['body' => fn (array $s) => ['subscriptions' => [['branch_id' => $s['branch']->id, 'mode' => 'ring']]], 'ok' => $o(200, 200, 403)],
    'PUT api/v1/me/order-alert-away' => ['body' => fn (array $s) => ['until' => null], 'ok' => $o(200, 200, 403)],
    // H1-S0
    'GET api/v1/staff/app/bootstrap' => ['ok' => $o(200, 200, 403)],
    'GET api/v1/staff/orders/{uuid}/cancel-preview' => ['params' => fn (array $s) => ['uuid' => $s['delivery_order']->uuid], 'body' => fn (array $s) => ['status' => 'canceled'], 'ok' => $o(200, 200, 403)],
    // H2. The settings are the owner's; confirm: a number that is there already, 200 without a code
    'POST api/v1/owner/branches/{id}/pause' => ['params' => fn (array $s) => ['id' => $s['branch']->id], 'body' => fn (array $s) => ['minutes' => 30], 'ok' => $o(200, 200, 403)],
    'DELETE api/v1/owner/branches/{id}/pause' => ['params' => fn (array $s) => ['id' => $s['branch']->id], 'ok' => $o(200, 200, 403)],
    'GET api/v1/partner/today' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'GET api/v1/partner/alert-settings' => ['body' => $branch, 'ok' => $o(200, 200, 403)],
    'PUT api/v1/partner/alert-settings' => ['body' => fn (array $s) => $branch($s) + ['sms_enabled' => true], 'ok' => $o(200, 403, 403)],
    'POST api/v1/partner/alert-settings/sms-phones' => ['body' => fn (array $s) => $branch($s) + ['phone' => '+998930000077'], 'ok' => $o(200, 403, 403)],
    'POST api/v1/partner/alert-settings/sms-phones/confirm' => ['body' => fn (array $s) => $branch($s) + ['phone' => '+998900000067', 'code' => '123456'], 'ok' => $o(200, 403, 403)],
    'DELETE api/v1/partner/alert-settings/sms-phones/{n}' => ['params' => fn (array $s) => ['n' => 1], 'body' => $branch, 'ok' => $o(200, 403, 403)],
];

return [
    'not_tenant' => $notTenant,
    'known' => [],
    'uncovered' => [
        'POST api/v1/owner/categories' => 'the platform category tree: super_admin only (EnsureUserHasRole:super_admin), no store actor gets past it',
        'POST api/v1/owner/settings/upload' => 'a multipart file upload; the harness sends JSON only',
        'POST api/v1/owner/menu-imports' => 'a multipart file upload; the harness sends JSON only (the import belongs to the caller\'s store: tests/Feature/MenuPhoto/MenuImportTest.php)',
        'POST api/v1/owner/menu-imports/{id}/photos/{n}' => 'a multipart file upload; the harness sends JSON only. Another store\'s import is 404 in tests/Feature/MenuPhoto/MenuImportTest.php',
        'POST api/v1/owner/stock/imports' => 'a multipart file upload; the harness sends JSON only. Another store\'s branch is 404 and expense 422 in tests/Feature/StockPhoto/StockImportTest.php',
        'POST api/v1/owner/stock/imports/{id}/photos/{n}' => 'a multipart file upload, as above: another store\'s import is 404 in the same test',
        'POST api/v1/owner/pos/sync/import' => 'a multipart file upload (a till\'s rescue file); the harness sends JSON only. The file names its till: another store\'s is 404 device_not_found (PosSyncImportTest::test_another_stores_till_is_not_found)',
        'POST api/v1/pos/shifts' => 'one open shift per till: the world\'s till keeps its shift open for every payment route (A\'s call answers 409 shift already open)',
        'POST api/v1/pos/clock/in' => 'the world clocks the cashier in so that clock/out is proved; clock in again is 409 (no ids in the route either)',
        'POST api/v1/pos/orders/{uuid}/close' => 'paying the last bill closes the order itself; close only finishes an order whose receipt was pending (409 order_not_settled otherwise)',
        'POST api/v1/pos/banquets/{uuid}/settlement/refund-excess' => 'needs a settled banquet paid beyond its final total (404 without a settlement)',
        'POST api/v1/pos/bookings/{uuid}/confirmation/send' => 'needs an SMS or Telegram confirmation channel configured for the branch (422 no_channel)',
        'POST api/v1/pos/customer-accounts/{uuid}/reminder' => 'needs a customer of the bot with the debtor\'s phone (422 no_telegram: the account is found, nothing is sent). Another store\'s and another branch\'s account are 404 in tests/Feature/Pos/DebtReminderTest.php',
        'POST api/v1/staff/orders/{uuid}/cash-refunded' => 'only a branch without a till marks it, and the world\'s has an open shift (409 use_till). Another store\'s order is 404 in tests/Feature/AdminOrders/StoreCashRefundTest.php',
        'POST api/v1/staff/orders/{uuid}/assembled' => 'needs an expo station and an order every station has finished (422 assembly_not_required)',
        'POST api/v1/orders/{uuid}/cancel' => 'the customer\'s own cancel: staff of the store are refused (403) for its own orders too; the customer is not a store actor',
        'POST api/v1/owner/stock/counts' => 'one open count per branch: the world keeps a draft count open for the other count routes (A\'s call answers 409 count_open). Another store\'s branch is 404 in tests/Feature/Stock/Api/StockControlPermissionsTest.php',
        'POST api/v1/owner/stock/counts/{uuid}/reopen' => 'needs a submitted count; the world\'s count is a draft (409 count_changed). StockControlPermissionsTest::test_another_store_reaches_nothing_of_this_one proves the 404 for a count of another store in the state the route needs',
        'GET api/v1/owner/stock/counts/{uuid}/review' => 'needs a submitted count; the world\'s count is a draft (409 count_changed). StockControlPermissionsTest::test_another_store_reaches_nothing_of_this_one proves the 404 for a count of another store in the state the route needs',
        'POST api/v1/owner/stock/counts/{uuid}/post' => 'needs a submitted count; the world\'s count is a draft (409 count_changed). StockControlPermissionsTest::test_another_store_reaches_nothing_of_this_one proves the 404 for a count of another store in the state the route needs',
        'GET api/v1/owner/stock/counts/{uuid}/variance' => 'needs a posted count; the world\'s count is a draft (409 count_changed). StockControlPermissionsTest::test_another_store_reaches_nothing_of_this_one proves the 404 for a count of another store in the state the route needs',
    ],
    'routes' => $pos + $owner + $rest + $courier + $dispatch + $courierCash + $partnerApp,
];
