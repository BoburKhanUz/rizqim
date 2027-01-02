<?php

return [
    // Selling goes on while Redis is away: before anything resolves the cache, the queue or the rate limiter
    App\Support\RedisAway\RedisAwayServiceProvider::class,
    // M2: change revisions: the pgsql connection whose query builder touches them on every write (first: before any query)
    App\Domain\Realtime\RealtimeServiceProvider::class,
    // M2: marketplace read model: the area/global documents' write hooks (App\Domain\Marketplace)
    App\Domain\Marketplace\MarketplaceServiceProvider::class,
    // Wave X7: "Do'kon ochilsa xabar bering": branch and store hooks that queue NotifyAreaDemand, the nightly sweep
    App\Domain\AreaDemand\AreaDemandServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    // P1-12: device guard, permissions Gate, audit observers, auth/device rate limits
    App\Providers\AccessServiceProvider::class,
    // OpenAPI docs (/docs/api) and the api-spec:export command (P1-11)
    App\Providers\ApiDocsServiceProvider::class,
    // P3-13: kitchen station routing (KitchenStationResolver)
    App\Domain\Pos\Setup\PosSetupServiceProvider::class,
    // P6-15: the daily menu, next batches and kompleks sections of GET /pos/bootstrap
    App\Domain\Pos\Menu\PosMenuServiceProvider::class,
    // P3-11: fiscal receipts (FiscalIssuer, FiscalLineBuilder, FiscalReadiness)
    App\Providers\FiscalServiceProvider::class,
    // Wave F: OFD marketplace operations: daily report, komitent check, conclusion test receipts (schedules, commands)
    App\Providers\OfdOperationsServiceProvider::class,
    // Wave P (receipts): a registered receipt's Telegram message to the order's customer (SendCustomerReceiptNotice)
    App\Domain\Receipts\CustomerReceiptsServiceProvider::class,
    // Wave F: RIZQIM's own OFD receipts of marketplace orders: the PaymentPaid and refund hooks that queue them
    App\Domain\Fiscal\Ofd\OfdMarketplaceOrdersServiceProvider::class,
    // P3-17: bookings, deposits, customer accounts (AdvanceLedger, CustomerAccountLedger)
    App\Providers\PosBookingServiceProvider::class,
    // P3-12: POS hall orders (PosOrderOpener), halls and tables
    App\Providers\PosOrdersServiceProvider::class,
    // P3-18: bills, payments, shifts, refunds, manager approvals (ManagerApprovals)
    App\Domain\Pos\Billing\PosBillingServiceProvider::class,
    // P3-31: offline limited mode: POST /pos/sync, the bootstrap's offline section
    App\Domain\Pos\Sync\PosSyncServiceProvider::class,
    // P6-13: order numbers and calling (PickupTracker, the bootstrap's queue section)
    App\Domain\Pos\Orders\PosQueueServiceProvider::class,
    // P6-33: KDS v2: the expo (assembly) station the kitchen core asks (AssemblyTracker)
    App\Domain\Pos\Kitchen\KdsServiceProvider::class,
    // P6-23: staff pay (the tips source of the tips component, the bootstrap's staff_pay section)
    App\Domain\Pos\StaffPay\StaffPayServiceProvider::class,
    // P6-22: tips (choy puli): the bootstrap's tips section
    App\Domain\Pos\Tips\PosTipsServiceProvider::class,
    // P6-34: packaging, 24/7 and the pickup time: the bootstrap's takeaway section, the scheduled pickups' minute job
    App\Domain\Pos\Takeaway\PosTakeawayServiceProvider::class,
    // P6-43: gift certificates: the VoucherLedger billing spends them through, their advance receipts' updates
    App\Domain\Pos\Vouchers\PosVouchersServiceProvider::class,
    // P6-41/P6-42: Click, Payme and UzQR QR at the till: the bootstrap's qr_payments section, bill-change cancel, expiry job
    App\Domain\Pos\QrPayments\PosQrPaymentsServiceProvider::class,
    // P6-51/P6-52: banquet events: the hold-expiry minute job, the bootstrap's banquet section
    App\Domain\Pos\Banquet\PosBanquetServiceProvider::class,
    // P6-53: the banquet payment schedule: re-plan on a changed total, the daily reminders, receipt updates
    App\Domain\Pos\Banquet\Payments\PosBanquetPaymentsServiceProvider::class,
    // P6-54: the banquet event day and final settlement: the event order's advance ledger, settled on order close
    App\Domain\Pos\Banquet\Ops\PosBanquetOpsServiceProvider::class,
    // P6-55: multiple brands in one kitchen: an order line's brand snapshot
    App\Domain\Pos\Brands\PosBrandsServiceProvider::class,
    // Phase 7 (K1): the courier app: `courier.access`, the `courier` rate limit, the bindings of its contracts
    App\Domain\Courier\CourierServiceProvider::class,
    // Phase 8 (H0): the partner's mobile app: `partner.envelope`, the rate limit of the test alarm
    App\Domain\Partner\PartnerServiceProvider::class,
    // P4-15: Monitoring: open-alerts attention source, alert evaluator schedule
    App\Providers\AdminMonitoringServiceProvider::class,
    // M3: the journal tables' monthly partitions: ensure / archive schedules (App\Support\Partitions)
    App\Providers\PartitionsServiceProvider::class,
    // P4-13: Bugun: attention sources (settlements, payouts, top-ups, invoices, terminals, fiscal), stats refresh
    App\Providers\AdminTodayServiceProvider::class,
    // P4-14: Buyurtmalar: order attention sources (unaccepted, late, no courier), platform.ops order events
    App\Providers\AdminOrdersServiceProvider::class,
    // P4-21: Billing v2: entitlements (plan features), plan.feature / billing.unlocked middleware, dunning schedule
    App\Providers\BillingServiceProvider::class,
    // P4-22: Ovqatxonalar: attention sources (applications, churn risk, CRM tasks), health refresh, public application form
    App\Providers\AdminStoresServiceProvider::class,
    // P4-23: Moliya: attention sources (payouts and adjustments waiting for a second approval)
    App\Providers\AdminFinanceServiceProvider::class,
    // P4-31: Ko'rsatkichlar and Excel exports: the export rate limit
    App\Providers\AdminMetricsServiceProvider::class,
    // P4-31: Mijozlar va yordam: the attention source of complaints waiting for the support team
    App\Providers\AdminCustomersServiceProvider::class,
    // P4-31: Tizim and Integratsiyalar: the attention source of orders an outside POS has not confirmed
    App\Providers\AdminSystemServiceProvider::class,
    App\Domain\CustomerApp\CustomerAppServiceProvider::class, // Phase 9 (C0-F): the customer mobile app: its configuration, the `customer-app` middleware
    // Phase 9 (C0-S1): the customer app's account commands (customer-app:prune, customer:change-phone)
    App\Domain\CustomerApp\Identity\IdentityServiceProvider::class,
    // Phase 9 (C0-S3): account deletion (config defaults, the `account-deletion-code` limit, the support command,
    // the attention source). Asking for a deletion is behind ACCOUNT_DELETION_ENABLED (config/account_deletion.php)
    App\Domain\Account\Deletion\AccountDeletionServiceProvider::class,
    // Entering a menu from photos (docs/MENU_PHOTO.md): the configured reader, menu-photo:sweep and menu-photo:check
    App\Domain\MenuPhoto\MenuPhotoServiceProvider::class,
    App\Domain\StockPhoto\StockPhotoServiceProvider::class,
    // RIZQIM's field agents: the rate limits of routes/api_agents.php
    App\Domain\Agents\AgentsServiceProvider::class,
];
