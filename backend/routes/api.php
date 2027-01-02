<?php

use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Auth\TelegramAuthController;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/telegram', [TelegramAuthController::class, 'authenticate'])->middleware('throttle:telegram-auth');
    });

    Route::middleware(['auth:sanctum', 'staff.store', 'throttle:api'])->group(function () {
        Route::get('/user', #[ApiDocResponse(200, description: '`deletion` faqat hisobni o\'chirish so\'rovi kutayotgan hisobda keladi (`POST /auth/telegram` dagi kabi). `account_deletion` (faqat `true`) hisobni o\'chirish yoqilgan va bu hisob uni so\'ray oladigan bo\'lsa keladi.', type: 'array{success: true, data: array{user: \App\Models\User, store: \App\Models\Store|null, sms_verification_required: bool, deletion?: array{state: string, execute_after?: string, held_reason?: string}, account_deletion?: bool}}')] function (Request $request) {
            $user = $request->user();
            $store = $user->store;
            if ($store) {
                $store->load('branches');
            }
            return response()->json([
                'success' => true,
                'data' => [
                    'user' => $user,
                    'store' => $store,
                    'sms_verification_required' => \App\Services\Sms\SmsDriver::verificationRequired(),
                    // Phase 9 (plan 2.6): + `deletion`, only while the account's deletion is waiting (as in POST /auth/telegram)
                    ...\App\Http\Controllers\Api\V1\Auth\TelegramAuthController::deletionOf($user),
                    // C0-S2: + `account_deletion: true` only where POST /me/deletion can be asked: on, a customer's own account
                    ...(\App\Domain\Account\Deletion\Http\EnsureAccountDeletionEnabled::enabled() && !\App\Domain\Account\Deletion\AccountDeletion::isStaffAccount($user) ? ['account_deletion' => true] : []),
                ]
            ]);
        });

        // Phone and profile changes (and the account linking behind them): never from a staff PIN session on a terminal
        // Phase 9 (C0-S3): `$whilePending` refuses the customer's writes that tie something new to an account waiting
        // for its deletion (409 deletion_pending). Reads, the payment link, an order's cancellation, the quote and
        // /me/deletion* are not behind it
        $whilePending = \App\Domain\Account\Deletion\Http\RefuseWhilePendingDeletion::class;
        Route::post('/phone/send-code', [\App\Http\Controllers\Api\V1\Auth\PhoneVerificationController::class, 'sendCode'])->middleware(['not-staff-session', $whilePending, 'throttle:otp-send']);
        Route::post('/phone/verify-code', [\App\Http\Controllers\Api\V1\Auth\PhoneVerificationController::class, 'verifyCode'])->middleware(['not-staff-session', $whilePending, 'throttle:otp-verify']);

        Route::middleware(['not-staff-session', $whilePending])->post('/user/profile', function (Request $request) {
            $user = $request->user();
            // The name is printed on stickers and receipts: control characters (a line break starts a printer command)
            // become one space; a name of nothing else is empty (422)
            if (is_string($request->input('name'))) {
                $request->merge(['name' => trim((string) preg_replace('/\p{Cc}+/u', ' ', $request->input('name')))]);
            }
            $data = $request->validate([
                'name' => 'required|string|max:255',
                'phone' => 'nullable|string|max:255',
                'address' => 'nullable|string|max:1000',
            ]);

            // With SMS verification on, a new phone may only be set via /phone/send-code + /phone/verify-code
            // (never by the store reviewers' account: StaffReview)
            if (array_key_exists('phone', $data)
                && (\App\Services\Sms\SmsDriver::verificationRequired() || \App\Services\Auth\StaffReview::isMarked($user))
                && (string) $data['phone'] !== (string) $user->phone) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'phone' => "Telefon raqamini o'zgartirish uchun uni SMS kod orqali tasdiqlang.",
                ]);
            }

            $user->update($data);
            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully.',
                'data' => $user,
            ]);
        });

        Route::get('/addresses', [\App\Http\Controllers\Api\V1\User\AddressController::class, 'index']);
        Route::post('/addresses', [\App\Http\Controllers\Api\V1\User\AddressController::class, 'store'])->middleware($whilePending);
        // Audit S7: a numeric id only (anything else is no route: 404, never an out-of-range literal in a query)
        Route::put('/addresses/{id}', [\App\Http\Controllers\Api\V1\User\AddressController::class, 'update'])->where('id', \App\Support\RowId::ROUTE_PATTERN)->middleware($whilePending);
        Route::delete('/addresses/{id}', [\App\Http\Controllers\Api\V1\User\AddressController::class, 'destroy'])->where('id', \App\Support\RowId::ROUTE_PATTERN)->middleware($whilePending);
        Route::get('/locations', [\App\Http\Controllers\Api\V1\LocationController::class, 'index']);

        // Server-side proxy to the geocoding provider (the Mini App must not call Nominatim itself)
        Route::get('/geocode/reverse', [\App\Http\Controllers\Api\V1\GeocodeController::class, 'reverse'])->middleware('throttle:geocode');
        Route::get('/geocode/search', [\App\Http\Controllers\Api\V1\GeocodeController::class, 'search'])->middleware('throttle:geocode');

        // Wave M2: /stores and /catalog from the marketplace read model (MarketplaceBrowse) with an ETag (MarketplaceEtag)
        Route::get('/stores', [\App\Http\Controllers\Api\V1\Store\StoreController::class, 'index'])->middleware([\App\Http\Middleware\ConditionalGet::using('none', \App\Domain\Marketplace\MarketplaceEtag::AREA_MAX_AGE), \App\Domain\Marketplace\MarketplaceBrowse::for('stores')]);
        Route::post('/stores/{id}/rate', [\App\Http\Controllers\Api\V1\StoreRatingController::class, 'rate'])->where('id', \App\Support\RowId::ROUTE_PATTERN)->middleware('throttle:store-ratings');
        Route::get('/catalog', [\App\Http\Controllers\Api\V1\Catalog\CatalogController::class, 'index'])->middleware([\App\Http\Middleware\ConditionalGet::using('none', \App\Domain\Marketplace\MarketplaceEtag::STORE_MAX_AGE), \App\Domain\Marketplace\MarketplaceBrowse::for('catalog')]);
        Route::get('/orders', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'index'])->middleware(\App\Http\Middleware\ConditionalGet::using('orders_feed', 300));
        Route::get('/notifications', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'notifications'])->middleware(\App\Http\Middleware\ConditionalGet::using('user', 300));
        Route::post('/notifications/read', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'markNotificationsRead']);
        // P1-21: an Idempotency-Key header makes a retried checkout return the first order instead of placing another
        Route::post('/orders', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'store'])->middleware([$whilePending, 'throttle:orders', \App\Http\Middleware\EnsureIdempotency::class . ':orders.store']);
        // Audit au4 F1: what POST /orders would charge (packaging, promo, delivery fee), priced by the same code; writes nothing
        // A preview that checks another promo code counts against the limit of POST /promo/validate (CountPromoPreview)
        Route::post('/orders/preview', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'preview'])
            ->middleware(['throttle:order-preview', \App\Http\Middleware\CountPromoPreview::class]);
        // Audit au4 F2: the checkout link of the caller's own unpaid online order, again (not bound to a tenant, like cancel)
        Route::post('/orders/{uuid}/payment-link', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'paymentLink'])->middleware('throttle:order-payment-link');
        // Phase 7 (K3): where the courier of the caller's own order is (not bound to a tenant, like cancel): the market pool
        Route::get('/orders/{uuid}/tracking', [\App\Domain\Courier\Http\Controllers\OrderTrackingController::class, 'show'])->whereUuid('uuid')->middleware('throttle:order-tracking');
        Route::post('/orders/{uuid}/complete', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'complete'])->middleware('tenant');
        // Not bound to a tenant (M4 stage 2): the caller's own order as a customer (user_id), whichever store it is at
        Route::post('/orders/{uuid}/cancel', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'cancel'])->middleware('throttle:order-cancel');
        Route::post('/orders/{uuid}/status', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'updateStatus'])->middleware('tenant');
        Route::post('/orders/{uuid}/assign-courier', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'assignCourier'])->middleware(['tenant', 'permission:orders.assign_courier']);
        // [P2-30] orders.assign_courier (owner, manager by default; the store may grant it) instead of the owner/manager roles
        Route::get('/couriers', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'couriers'])->middleware(['tenant', 'permission:orders.assign_courier']);
        // Audit S5: reports.view (an owner may take it from the manager role), next to the owner/manager role check inside
        Route::post('/reports/export', [\App\Http\Controllers\Api\V1\Order\OrderController::class, 'exportReport'])->middleware(['tenant', 'permission:reports.view', 'throttle:report-export']);
        Route::post('/promo/validate', [\App\Http\Controllers\Api\V1\PromoCodeController::class, 'validateCode'])->middleware([$whilePending, 'throttle:promo']);

        // Complaints Routes
        // GET is the store's list for staff (tenant) and the customer's own list (no store: not bound)
        // Audit S5: the store's list is orders.view, checked in the controller (the route is the customer's too)
        Route::get('/complaints', [\App\Http\Controllers\Api\V1\Order\ComplaintController::class, 'index'])->middleware('tenant');
        Route::post('/complaints', [\App\Http\Controllers\Api\V1\Order\ComplaintController::class, 'store'])->middleware('throttle:complaints');
        // Audit S5: answering for the store is orders.manage (owner, manager by default)
        Route::post('/complaints/{id}/reply', [\App\Http\Controllers\Api\V1\Order\ComplaintController::class, 'reply'])->middleware(['tenant', 'permission:orders.manage'])->where('id', \App\Support\RowId::ROUTE_PATTERN);
        Route::post('/complaints/{id}/escalate', [\App\Http\Controllers\Api\V1\Order\ComplaintController::class, 'escalate'])->where('id', \App\Support\RowId::ROUTE_PATTERN);

        // The store's catalog, staff, money and settings: a tenant route group (M4 stage 2: TenantContext bound to the
        // caller's store; /stores and /catalog above stay unbound: an owner's token sees every store there)
        Route::middleware('tenant')->group(function () {
            // Owner Catalog Routes
            // [P2-30] by permission, not role: menu.view reads (managers, cashiers... by default), menu.manage writes (owner)
            Route::get('/owner/categories', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'getCategories'])->middleware('permission:menu.view');
            Route::post('/owner/categories', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'storeCategory'])->middleware('role:super_admin');

            Route::get('/owner/products', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'getProducts'])->middleware('permission:menu.view');
            Route::middleware('permission:menu.manage')->group(function () {
                Route::post('/owner/products', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'storeProduct']);
                Route::post('/owner/products/{id}', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'updateProduct'])->where('id', \App\Support\RowId::ROUTE_PATTERN); // POST, not PUT: multipart/form-data
                Route::delete('/owner/products/{id}', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'deleteProduct'])->where('id', \App\Support\RowId::ROUTE_PATTERN);
                // [P2-30] remove the product's image (and its thumbnails)
                Route::delete('/owner/products/{id}/image', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'deleteImage'])->where('id', \App\Support\RowId::ROUTE_PATTERN);
                // [P3-26] only the fiscal fields (MXIK, package code, VAT, kind, variant receipt units): the fiscal bulk edit
                Route::patch('/owner/products/{id}/fiscal', [\App\Http\Controllers\Api\V1\Store\OwnerCatalogController::class, 'updateFiscal'])->where('id', \App\Support\RowId::ROUTE_PATTERN);
            });

            // Managers toggle availability for their own branch (enforced in the controller)
            Route::middleware('role:owner,manager')->group(function () {
                // Audit S5: by permission too, as the panel's stop-list screen (stoplist.manage; menu.manage for the owner's menu editor)
                Route::get('/owner/branch-variants', [\App\Http\Controllers\Api\V1\Catalog\BranchProductVariantController::class, 'index'])->middleware('permission:menu.view,stoplist.manage,menu.manage');
                Route::post('/owner/branch-variants', [\App\Http\Controllers\Api\V1\Catalog\BranchProductVariantController::class, 'update'])->middleware('permission:stoplist.manage,menu.manage');
            });

            // [P1-14] Server-side sales aggregates for the Mini App's analytics screen (a branch manager sees their branch only)
            Route::get('/owner/analytics', [\App\Http\Controllers\Api\V1\Store\OwnerAnalyticsController::class, 'index'])->middleware(['role:owner,manager', 'permission:reports.view']);

            // Staff, money and settings: not from a staff PIN session on a terminal (docs/AUTH.md)
            Route::middleware(['role:owner', 'not-staff-session'])->group(function () {
                // Owner Employee Routes
                Route::get('/owner/employees', [\App\Http\Controllers\Api\V1\Store\OwnerEmployeeController::class, 'index']);
                Route::post('/owner/employees/invite', [\App\Http\Controllers\Api\V1\Store\OwnerEmployeeController::class, 'generateInvite']);
                Route::post('/owner/employees/{id}/transfer', [\App\Http\Controllers\Api\V1\Store\OwnerEmployeeController::class, 'updateBranch']);
                Route::get('/owner/employees/{id}/unpaid', [\App\Http\Controllers\Api\V1\Store\OwnerEmployeeController::class, 'unpaid']);
                Route::delete('/owner/employees/{id}', [\App\Http\Controllers\Api\V1\Store\OwnerEmployeeController::class, 'destroy']);

                // Owner Finance Routes (P2-30: GET /owner/finance is finance.view, below; payouts and top-up stay the owner's)
                // Audit au4 F6: an Idempotency-Key per form attempt makes a double tap or a retry one payout request
                Route::post('/owner/payouts', [\App\Http\Controllers\Api\V1\Store\OwnerFinanceController::class, 'requestPayout'])->middleware(\App\Http\Middleware\EnsureIdempotency::class . ':owner.payouts.store');
                Route::post('/owner/finance/top-up', [\App\Http\Controllers\Api\V1\Store\OwnerFinanceController::class, 'initiateTopup']);

                // Owner Settings Routes
                Route::get('/owner/settings', [\App\Http\Controllers\Api\V1\Store\OwnerSettingsController::class, 'index']);
                Route::post('/owner/settings', [\App\Http\Controllers\Api\V1\Store\OwnerSettingsController::class, 'update']);
                Route::post('/owner/settings/upload', [\App\Http\Controllers\Api\V1\Store\OwnerSettingsController::class, 'upload']);
            });

            // [P2-30] Balances and recent money movements: finance.view (the owner; an owner may grant it to managers), as
            // the finance history endpoints; never from a terminal PIN session
            Route::get('/owner/finance', [\App\Http\Controllers\Api\V1\Store\OwnerFinanceController::class, 'index'])->middleware(['not-staff-session', 'permission:finance.view']);
        });

        // Feature flags (Pennant) of the user's store; toggled in Superadmin > Feature flaglar
        Route::get('/features', [\App\Http\Controllers\Api\V1\FeatureController::class, 'index']);
    });

    // Wave P step 2 (docs/ANALYTICS_PLAN.md A.4): the Mini App's analytics batches. A signed-in customer only, not a
    // tenant route, and outside the `api` group's shared limit: its own limiter, so analytics never spends the budget
    // of an order or payment call (and an analytics 429 never reaches them)
    Route::post('/analytics/events', [\App\Http\Controllers\Api\V1\Analytics\EventController::class, 'store'])->middleware(['auth:sanctum', 'throttle:analytics-events']);

    // Wave X7: "Do'kon ochilsa xabar bering": the customer's own requests for a pin nobody delivers to (no tenant)
    require __DIR__ . '/api_area_demand.php';

    // Wave P step 5 (docs/ANALYTICS_PLAN.md 4.2, A.4): the rizqim.uz page-visit beacon. No token, not a tenant route, outside the
    // `api` group's shared limit (its own limiter, 30 a minute per address); always 204, stores nothing while
    // analytics.landing.enabled is off
    Route::post('/landing/visits', [\App\Http\Controllers\Api\V1\Landing\LandingVisitController::class, 'store'])->middleware('throttle:landing-visits');

    // Wave P step 6 (docs/ANALYTICS_PLAN.md 4.7, A.4): the apps' own error reports. No auth middleware on the web one (a
    // sign-in page reports too; a token, when sent, is resolved by ClientErrorCaller); the POS apps use the terminal's
    // token. Not tenant routes, and outside the `api` group's shared limit: their own limiters. As every POS change, the
    // POS one takes an optional Idempotency-Key: a batch the app sends again from its offline file (the first answer
    // was lost) is then counted once
    Route::post('/client-errors', [\App\Http\Controllers\Api\V1\ClientErrors\ClientErrorController::class, 'store'])->middleware('throttle:client-errors');
    Route::post('/pos/client-errors', [\App\Http\Controllers\Api\V1\ClientErrors\ClientErrorController::class, 'storePos'])
        ->middleware(['auth:device', 'throttle:pos-client-errors', \App\Http\Middleware\EnsureIdempotency::class . ':pos.client-errors,optional']);

    // Decoupled Billing Webhooks (server-to-server: no auth; a generous per-IP limit that a provider's bursts never reach)
    Route::post('/payments/click/webhook', [\App\Http\Controllers\Api\V1\Payment\ClickWebhookController::class, 'handle'])->middleware('throttle:payment-webhooks');
    Route::post('/payments/payme/webhook', [\App\Http\Controllers\Api\V1\Payment\PaymeWebhookController::class, 'handle'])->middleware('throttle:payment-webhooks');
    // Wave P: Paylov Checkout callbacks (transaction.check / perform) and the cancel webhook
    Route::post('/payments/paylov/webhook', [\App\Http\Controllers\Api\V1\Payment\PaylovWebhookController::class, 'handle'])->middleware('throttle:payment-webhooks');

    // Telegram Webhook
    Route::post('/telegram/webhook', [\App\Http\Controllers\Api\V1\Telegram\TelegramWebhookController::class, 'handle'])
        ->middleware(\App\Http\Middleware\VerifyTelegramSecretToken::class);

    // P1-24: delivery zones and the delivery quote (public, read-only; docs/ZONES.md)
    Route::get('/stores/{store}/zones', [\App\Http\Controllers\Api\V1\Delivery\DeliveryZoneController::class, 'index'])->middleware('throttle:delivery-zones');
    Route::get('/delivery/quote', [\App\Http\Controllers\Api\V1\Delivery\DeliveryZoneController::class, 'quote'])->middleware('throttle:delivery-quote');

    // P1-12: refresh tokens, devices, terminal pairing, staff PIN sessions, permissions, audit log
    require __DIR__ . '/api_access.php';
    require __DIR__ . '/api_customer.php'; // Phase 9 (C0-F): the customer mobile app's sign-in steps, account and release gate
    // Phase 9 (C0-S3): account deletion, for the Mini App and the mobile app alike: NOT inside api_customer.php's
    // `customer-app` group (the Mini App must reach it while the mobile app is off). Asking for a deletion is behind
    // its own setting, ACCOUNT_DELETION_ENABLED (off: 403 account_deletion_off); the state and the cancellation
    // always answer (EnsureAccountDeletionEnabled)
    Route::middleware(\App\Domain\Account\Deletion\Http\EnsureAccountDeletionEnabled::class)
        ->group(app_path('Domain/Account/Deletion/Http/routes.php'));

    // P1-21: menu model: availability, modifiers, batches, stop-list, channel prices, service fees (docs/MENU.md)
    require __DIR__ . '/api_menu.php';

    // P1-23: tariff plan and subscription invoices for the owner (docs/BILLING.md)
    require __DIR__ . '/api_billing.php';

    // P2-12: management API for the partner web panel: zones, branches, staff, reports, money history (docs/API.md)
    require __DIR__ . '/api_management.php';

    // P2-11: staff orders (board, Mini App staff screens, kitchen display) and the kitchen bump (docs/API.md §9)
    require __DIR__ . '/api_staff_orders.php';

    // P3-13: POS settings: kitchen stations, printers, branch POS settings, GET /pos/bootstrap (docs/API.md)
    require __DIR__ . '/api_pos_setup.php';

    // P3-11: fiscal settings, readiness, receipts list and retry for the web panel (docs/API.md)
    require __DIR__ . '/api_fiscal.php';

    // P6-16: card flow of the branches (bank terminal, smart kassa, checklist) and bank terminal day reports
    require __DIR__ . '/api_fiscal_terminal.php';

    // P3-17: bookings, pre-orders, deposits and customer accounts (nasiya) (docs/API.md "Bron va nasiya")
    require __DIR__ . '/api_pos_bookings.php';

    // P3-12: halls, tables, room tariffs, per-guest items (web panel) and POS hall orders: floor, rounds, send, void,
    // move, merge, charges (docs/API.md)
    require __DIR__ . '/api_pos_hall.php';

    // P6-24/P6-26: the hostess' waitlist and table states, handing a table to another waiter, a line's guest number, the
    // table booking rules and the owner's waitlist view (docs/API.md "Hostes, ofitsiantni almashtirish va stol broni")
    require __DIR__ . '/api_pos_hostess.php';

    // P3-18: bills, split, payments, refunds, shifts with X/Z, manager approvals (docs/API.md "Schyot, to'lov va smena")
    require __DIR__ . '/api_pos_billing.php';

    // P3-31: offline limited mode: POST /pos/sync, sync status and errors (docs/API.md "Internetsiz rejim")
    require __DIR__ . '/api_pos_sync.php';

    // P6-13: order numbers and calling: pickup board, till number blocks, ready / call / handed (docs/API.md)
    require __DIR__ . '/api_pos_queue.php';

    // P6-14: the customer display: state, pickup board for the display, the till's cart feed (docs/API.md)
    require __DIR__ . '/api_pos_display.php';

    // P6-33: KDS v2: the expo station's bump, kitchen time targets, the prep time report (docs/API.md)
    require __DIR__ . '/api_pos_kds.php';

    // P6-22: service charge variants and tips (choy puli): owner settings, report, corrections, pool split; /pos/tips
    require __DIR__ . '/api_pos_tips.php';

    // P6-23: staff pay: wage rules, work sessions, pay statements (owner) and the clock-in/out of the till (docs/API.md
    // "Ish haqi qoidalari")
    require __DIR__ . '/api_pos_staff_pay.php';

    // P6-32: the branch's sticker and label settings (owner; the `labels` module)
    require __DIR__ . '/api_pos_labels.php';

    // P6-34: packaging rules, the pickup time, 24/7 business days (owner, till, Mini App pickup slots)
    require __DIR__ . '/api_pos_takeaway.php';

    // P6-43: gift certificates (sell, look up), promo codes on POS orders, the owner's certificates page
    require __DIR__ . '/api_pos_vouchers.php';

    // P6-41/P6-42: Click, Payme and UzQR dynamic QR at the till: owner settings, the till's QR, poll, cancel
    require __DIR__ . '/api_pos_qr.php';

    // P6-51/P6-52: banquet events: calendar, events, prices and their freeze; the owner's packages, extras, hall rent and
    // settings (docs/API.md "Tadbirlar")
    require __DIR__ . '/api_pos_banquets.php';

    // P6-53: the banquet payment schedule, advance receipts, bank transfers, cancellation, the "Tadbirlar" report
    require __DIR__ . '/api_pos_banquet_payments.php';

    // P6-54: the banquet production sheet, osh calculator, shopping list, contract, event day and final settlement
    require __DIR__ . '/api_pos_banquet_ops.php';

    // P6-55: brands in one kitchen, the ingredient stop-list, the channel net revenue report (docs/API.md)
    require __DIR__ . '/api_pos_brands.php';

    // Wave A1: the cost card: ingredients and prices, recipes, the menu's margin table (docs/COSTING.md)
    require __DIR__ . '/api_costing.php';

    // Wave A2: the stock ledger's pages: balances, movements, stock-in (docs/STOCK.md)
    require __DIR__ . '/api_stock.php';

    // Phase 7 (K1-S0): the courier app (/courier/*) and the staff's side of it (/dispatch/*): docs/PHASE7_PLAN.md 7.2, 7.3
    require __DIR__ . '/api_courier.php';
    require __DIR__ . '/api_dispatch.php';

    // Stage 2 of the couriers' plan: RIZQIM's own couriers (/fleet/courier/*, docs/FLEET_API.md)
    require __DIR__ . '/api_fleet.php';

    // RIZQIM's field agents: their Mini App and its bot (/agents/*, docs/AGENTS.md)
    require __DIR__ . '/api_agents.php';

    // Phase 8 (H0-S0): the partner's mobile app: the alarm of a new order (docs/PHASE8_PLAN.md 6.2)
    require __DIR__ . '/api_partner.php';

    // P4-11: the Boshqaruv markazi's admin API (/admin/*: own admin token with 2FA, team permissions, audit;
    // docs/API.md "Admin API")
    require __DIR__ . '/api_admin.php';
});
