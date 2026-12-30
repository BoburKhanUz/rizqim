<?php

/*
| P3-11: fiscal receipts (App\Domain\Fiscal, docs/API.md "Fiskal cheklar"). A store picks its driver in
| stores.fiscal_settings.driver; a store whose fiscal mode is off always uses the `null` driver ("fiskal emas").
*/

return [

    // The driver of a store that turned fiscal mode on without choosing one. Until a real virtual kassa provider is
    // connected (P3-32) both drivers produce receipts marked non_fiscal ("Bu fiskal chek emas").
    'default_driver' => env('FISCAL_DRIVER', 'sandbox'),

    // name => class implementing App\Domain\Fiscal\Gateways\FiscalGateway
    'drivers' => [
        'sandbox' => App\Domain\Fiscal\Gateways\SandboxFiscalGateway::class,
        'null' => App\Domain\Fiscal\Gateways\NullFiscalGateway::class,
    ],

    // Wave F: drivers of receipts the PLATFORM issues itself (FiscalService::issueWith). Deliberately not in `drivers`:
    // that list is what a store may choose as its own (POS) driver (FiscalSettings, GET /owner/fiscal/settings), and
    // a store must never be able to route its till receipts through RIZQIM's marketplace certificate.
    'platform_drivers' => [
        'ofd_marketplace' => App\Domain\Fiscal\Ofd\OfdMarketplaceGateway::class,
    ],

    // The regime a store that has not chosen one is treated as (stores.tax_regime null): the standard 12% VAT
    'default_tax_regime' => 'vat',

    // The ways out of a sale whose receipt was refused or never answered (App\Domain\Fiscal\RefusedWaysOut): its content
    // put right and sent again, a receipt made on another device marked by hand, a refund before the receipt, a shift
    // that closes over it. Off: every answer is what it was before them. It must be on before the first real provider is.
    // Turn it on only after the deploy that brought it has finished, the queue workers restarted: a worker still running
    // the code of before does not write how an attempt ended, and a receipt refused before and unanswered now would look
    // like one the provider does not hold
    'refused_ways_out' => filter_var(env('FISCAL_REFUSED_WAYS_OUT', false), FILTER_VALIDATE_BOOLEAN),

    // The owner's answers for them. Read by App\Domain\Fiscal\RefusedWaysOut only
    'manual_mark' => [
        // A photo of the paper receipt: required or optional
        'photo_required' => false,
        // The store's manager may mark, or the owner only
        'manager_may_mark' => true,
    ],
    // A sale the provider never held, given back whole: neither a sale nor a refund receipt is sent
    'full_refund_without_receipts' => true,

    'retry' => [
        // Attempts per receipt (the first one included) before it is marked `failed`; a manual retry adds one more
        'max_attempts' => (int) env('FISCAL_RETRY_MAX_ATTEMPTS', 12),
        // Wait after the n-th failed attempt (the last value repeats): 30 s, 1, 2, 5, 10, 30 min, then hourly
        'backoff_seconds' => [30, 60, 120, 300, 600, 1800, 3600],
        // How long an attempt holds a receipt: a worker that died mid-call is picked up again after this. At least twice
        // what all the requests of one attempt may take together (Gateways\FiscalGateway; the OFD: 2 × its `timeout`)
        'lease_seconds' => (int) env('FISCAL_RETRY_LEASE_SECONDS', 120),
        'queue' => env('FISCAL_QUEUE', 'default'),
        // Wave M3: the sweep looks this many days back (partition pruning); a receipt still pending after that is
        // marked failed ("Qayta yuborish" by hand), never left pending for ever
        'max_age_days' => (int) env('FISCAL_RETRY_MAX_AGE_DAYS', 30),
    ],

    // Wave M3: a second request with the same receipt key waits at most this long for the first one's transaction
    // (FiscalReceiptLock), then fails as a transient database error (lock_not_available) and is retried
    'idempotency' => [
        'lock_timeout_ms' => (int) env('FISCAL_IDEMPOTENCY_LOCK_TIMEOUT_MS', 5000),
    ],

    'sandbox' => [
        // Where the fake receipt QR points: a reserved, never-resolving domain, so nobody mistakes it for a real check
        'qr_base_url' => env('FISCAL_SANDBOX_QR_URL', 'https://fiscal-sandbox.invalid/check'),
        // Upper bound for stores.fiscal_settings.sandbox.latency_ms
        'max_latency_ms' => 3000,
        // Review P6 S#4: sandbox smart kassas whose id does not start with the store's STIR, kassa id => STIR (the
        // platform's table; SandboxFiscalGateway::kassaBelongsTo). Owners cannot add to it.
        'kassas' => [],
    ],

    /*
    | Wave F: RIZQIM's own receipts for marketplace (Mini App / mobile) orders, sent straight to the OFD as komissioner
    | (App\Domain\Fiscal\Ofd; technical instruction v6.5, model 2.1). OFF by default: with `enabled` false no order is
    | routed here. Receipts already written with the driver still finish. The private key is a file in `key_dir`
    | (outside the repository, the image and storage/app); the database holds the certificate and the key's file name.
    */
    'ofd_marketplace' => [
        'enabled' => filter_var(env('OFD_MARKETPLACE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        // emulator | test | production. Only `production` receipts are fiscal: the others are marked non_fiscal and
        // never shown or sent to a customer
        'environment' => env('OFD_MARKETPLACE_ENV', 'emulator'),
        // Empty: `test` uses the specification's test server, `emulator` this application's own emulator routes;
        // `production` has no default (the address is not in the specification) and must be set
        'base_url' => env('OFD_MARKETPLACE_BASE_URL'),
        'default_base_urls' => [
            'test' => 'https://test.ofd.uz',
            'emulator' => rtrim((string) env('APP_URL', 'http://localhost'), '/') . '/_ofd-emulator',
        ],
        // The OFD's root certificate (PEM file) the TLS connection is verified against; empty: the system's store
        'ca_file' => env('OFD_MARKETPLACE_CA_FILE'),
        // Optional egress proxy (receipts may have to leave from an allow-listed address)
        'proxy' => env('OFD_MARKETPLACE_PROXY'),
        'connect_timeout' => (int) env('OFD_MARKETPLACE_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('OFD_MARKETPLACE_TIMEOUT', 15),
        // Payment methods whose platform-collected orders are routed to the OFD
        'methods' => array_values(array_filter(array_map('trim', explode(',', (string) env('OFD_MARKETPLACE_METHODS', 'click,payme,paylov'))))),
        'key_dir' => env('OFD_MARKETPLACE_KEY_DIR', '/run/secrets/ofd'),
        'daily_report' => filter_var(env('OFD_MARKETPLACE_DAILY_REPORT', true), FILTER_VALIDATE_BOOLEAN),
        // How many ended days each run of ofd:daily-report looks back for a report that is missing or not accepted
        'daily_report_days' => (int) env('OFD_MARKETPLACE_DAILY_REPORT_DAYS', 7),
        // ofd:reconcile (hourly): paid payments of OFD-route orders of the last `days` days without a sale receipt
        // get their receipt job queued again
        'reconcile' => [
            'days' => (int) env('OFD_MARKETPLACE_RECONCILE_DAYS', 7),
        ],
        // The receipt's `Time` and the report day are Tashkent time (UTC+5)
        'timezone' => 'Asia/Tashkent',
        // The OFD refuses a `Time` more than 24 h old (code 100): a receipt still unsent after this many hours is
        // re-timed and re-signed before it is sent
        'retime_after_hours' => 23,
        // The tax service's receipt hosts: their http:// links are upgraded to https:// (customers are only shown https
        // links), and only a production receipt whose link is on one of them counts as fiscal
        'qr_https_hosts' => ['ofd.soliq.uz'],
        // A line's VAT (OfdReceiptMapper::vat). The specification states no rule; all of its examples are
        // floor(Price × rate / (100 + rate)) on the Price BEFORE discounts: `gross` + `floor`, the default. The tills'
        // rule (on what was paid, half up) is `net` + `half_up`: switch only if the OFD refuses the default
        'vat_base' => env('OFD_MARKETPLACE_VAT_BASE', 'gross'),
        'vat_rounding' => env('OFD_MARKETPLACE_VAT_ROUNDING', 'floor'),
        // FiscalLine::$unit labels that mark a service line (OwnerType 2); every other line is a product (OwnerType 1)
        'service_units' => ['xizmat', 'услуга', 'service'],
        // Helper APIs (komitent list, VAT payer status, VFM list): server .env only
        'txkm' => [
            'url' => env('OFD_TXKM_URL', 'https://txkm.soliq.uz/api/txkm-api'),
            'login' => env('OFD_TXKM_LOGIN'),
            'password' => env('OFD_TXKM_PASSWORD'),
            'commissioner_tin' => env('OFD_COMMISSIONER_TIN'),
        ],
        // The MXIK catalogue (code and package lookups)
        'tasnif_url' => env('OFD_TASNIF_URL', 'https://tasnif.soliq.uz/api/cl-api'),
        // App\Domain\Fiscal\Ofd\Emulator: a fake OFD inside this application (routes/ofd_emulator.php), never in
        // production. `ca_dir` empty: storage/app/ofd-emulator
        'emulator' => [
            'enabled' => filter_var(env('OFD_EMULATOR_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'ca_dir' => env('OFD_EMULATOR_CA_DIR'),
            // Also refuse (code 10) a line whose VAT is not what vat_base / vat_rounding give: rehearses the rule
            'strict_vat' => filter_var(env('OFD_EMULATOR_STRICT_VAT', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    // Receipt lines for charges that are not menu items (FiscalLineBuilder::forCharge). A store overrides any of them
    // in fiscal_settings.charges.<key>. MXIK codes found in the research (docs/research/reports, "Choyxona", 5):
    // 10202002003000002 "boshqa bron va joy band qilish xizmatlari", 10202002004000001 "majburiy depozit uchun
    // oldindan to'lov". Room fee, place fee, minimum-spend top-up and service charge belong to group 10202002, but
    // their exact codes are not published: the owner must set them (checked on tasnif.soliq.uz) before selling them.
    'charges' => [
        'room_fee' => ['name' => 'Xona puli', 'mxik' => null, 'unit' => 'xizmat'],
        'place_fee' => ['name' => 'Joy puli', 'mxik' => null, 'unit' => 'xizmat'],
        'min_spend_topup' => ['name' => "Minimal summaga qo'shimcha", 'mxik' => null, 'unit' => 'xizmat'],
        'service_charge' => ['name' => 'Xizmat haqi', 'mxik' => null, 'unit' => 'xizmat'],
        'deposit' => ['name' => 'Zaklad (bron)', 'mxik' => '10202002004000001', 'unit' => 'xizmat'],
        'booking_fee' => ['name' => 'Bron xizmati', 'mxik' => '10202002003000002', 'unit' => 'xizmat'],
        'credit' => ['name' => "Qarz to'lovi (nasiya)", 'mxik' => '10202002004000001', 'unit' => 'xizmat'],
        // Delivery of an online order (P3-14, Payme/Click receipts): group 10202002, exact code not published
        'delivery' => ['name' => 'Yetkazib berish', 'mxik' => null, 'unit' => 'xizmat'],
        // P6-34 (B8): the packaging lines (a bag, a disposable container) whose rule has no code of its own; the owner
        // sets the code from tasnif.soliq.uz (a goods code, not a service of group 10202002)
        'packaging' => ['name' => 'Qadoq', 'mxik' => null, 'unit' => 'dona'],
    ],

];
