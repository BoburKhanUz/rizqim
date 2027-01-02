<?php

namespace App\Console\Commands;

use App\Domain\Agents\Agents;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Database\OwnerConnection;
use App\Support\Tenancy\TenantRls;
use Illuminate\Console\Command;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CheckProductionConfigCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:check-production';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fail (exit 1) on production-unsafe settings (APP_ENV production or staging): APP_DEBUG, APP_KEY, TELEGRAM_ALLOW_MOCK_AUTH, TELEGRAM_WEBHOOK_SECRET, TELEGRAM_WEBAPP_URL, Reverb keys, default super admin password, COURIER_CODE_KEY lost while deliveries wait for a code, weak values of the staff apps\' review sign-in; warns on a payment provider in test mode or switched off (production) and on an active Click/Payme platform account missing merchant_id / service_id / secret_key';

    private const DEFAULT_SEED_PASSWORD = '12345678';

    /**
     * Deployed environments (Docker). Staging runs the same image and passes every check below; the only
     * production-only rule is the APP_ENV value itself ("production"). Everything else (debug off, APP_KEY, Telegram
     * secrets, HTTPS Mini App URL, Reverb keys, no default super admin password) is enforced on staging as well, because
     * staging is reachable from the internet and holds real-looking test data.
     */
    private const DEPLOYED_ENVIRONMENTS = ['production', 'staging'];

    public function handle(): int
    {
        $problems = [];

        if (!in_array(config('app.env'), self::DEPLOYED_ENVIRONMENTS, true)) {
            $problems[] = 'APP_ENV="' . config('app.env') . '" — "production" (staging serverida "staging") bo\'lishi shart';
        }

        if (config('app.debug')) {
            $problems[] = 'APP_DEBUG=true — false bo\'lishi shart (xatolik sahifalari maxfiy ma\'lumotlarni ochib beradi)';
        }

        // One key for every process (web, queue, scheduler; each Docker container): sessions, cookies and encrypted
        // data written by one must be readable by the others, so production never generates its own
        if (blank(config('app.key'))) {
            $problems[] = 'APP_KEY o\'rnatilmagan — bir marta yarating va backend/.env ga yozing (php artisan key:generate --show, yoki: echo "base64:$(openssl rand -base64 32)"); productionda kalit avtomatik yaratilmaydi';
        }

        if (config('telegram.allow_mock_auth')) {
            $problems[] = 'TELEGRAM_ALLOW_MOCK_AUTH=true — false bo\'lishi shart (imzosiz Telegram login)';
        }

        $webhookSecret = (string) config('services.telegram.webhook_secret');
        if ($webhookSecret === '') {
            $problems[] = 'TELEGRAM_WEBHOOK_SECRET o\'rnatilmagan — Telegram webhook barcha yangilanishlarni rad etadi (403)';
        } elseif (!preg_match('/^[A-Za-z0-9_-]{1,256}$/', $webhookSecret)) {
            $problems[] = 'TELEGRAM_WEBHOOK_SECRET faqat A-Z, a-z, 0-9, "_" va "-" belgilaridan iborat bo\'lishi kerak (1-256 belgi)';
        }

        // Every bot button opens the Mini App at this address; without it the buttons are left out
        $webAppUrl = trim((string) config('services.telegram.webapp_url'));
        if ($webAppUrl === '') {
            $problems[] = 'TELEGRAM_WEBAPP_URL o\'rnatilmagan — bot xabarlarida Mini App tugmalari bo\'lmaydi (Mini App\'ning https:// manzilini yozing)';
        } elseif (!str_starts_with(strtolower($webAppUrl), 'https://')) {
            $problems[] = 'TELEGRAM_WEBAPP_URL https:// bilan boshlanishi kerak — Telegram Mini App\'ni faqat HTTPS manzildan ochadi';
        }

        // The OFD emulator answers like the tax server but registers nothing (staging may rehearse with it)
        if (config('app.env') === 'production'
            && (config('fiscal.ofd_marketplace.emulator.enabled') || \Illuminate\Support\Facades\Route::has('ofd-emulator.ofd'))) {
            $problems[] = 'OFD_EMULATOR_ENABLED=true — productionda o\'chiq bo\'lishi shart (OFD emulyatori chek ro\'yxatdan o\'tkazmaydi)';
        }

        // Public API docs (Scramble) are fine on staging but list every endpoint to anyone on production
        if (config('app.env') === 'production' && config('scramble.access.public') === true) {
            $this->warn('OGOHLANTIRISH: API_DOCS_PUBLIC=true — /docs/api va spetsifikatsiya hammaga ochiq; productionda o\'chiring (o\'chiq bo\'lsa hujjat faqat repozitoriyda: packages/api-spec/openapi.json).');
        }

        // M3: who hears of an alert, and of the server itself being down (docs/OPERATIONS.md, 21-bo'lim)
        if (trim((string) config('services.telegram.ops_chat_id')) === '') {
            $this->warn(trim((string) config('services.telegram.superadmin_chat_id')) === ''
                ? "OGOHLANTIRISH: TELEGRAM_OPS_CHAT_ID (va TELEGRAM_SUPERADMIN_CHAT_ID) bo'sh: monitoring ogohlantirishlari hech kimga yuborilmaydi. Guruh ID sini backend/.env ga yozing."
                : "OGOHLANTIRISH: TELEGRAM_OPS_CHAT_ID bo'sh: monitoring ogohlantirishlari superadmin chatiga ketadi. RIZQIM egasi va texnik yordamchi bor guruh ID sini yozing.");
        }
        if (trim((string) config('monitoring.healthchecks_ping_url')) === '') {
            $this->warn("OGOHLANTIRISH: HEALTHCHECKS_PING_URL bo'sh: server yoki scheduler to'xtasa hech kim xabar bermaydi. healthchecks.io da bepul tekshiruv ochib, manzilini ildizdagi .env ga yozing (docs/OPERATIONS.md, 21-bo'lim).");
        }

        $problems = array_merge($problems, $this->reverbProblems(), $this->databaseRoleProblems(), $this->tenantRlsProblems(), $this->ofdMarketplaceProblems(), $this->courierCodeProblems(), $this->accountProblems(), $this->accountDeletionProblems(), $this->staffReviewProblems(), $this->agentProblems());
        $this->warnPaymentProviders();
        $this->warnPaymentCredentials();
        $this->warnCourierTracking();
        $this->warnMenuPhoto();
        $this->warnStockPhoto();
        $this->warnCustomerAppAddresses();

        if ($problems !== []) {
            $this->error('XAVFLI SOZLAMALAR: production uchun ishga tushirish rad etildi.');
            foreach ($problems as $problem) {
                $this->line('  - ' . $problem);
            }
            $this->line('backend/.env ni tuzating (keyin: php artisan config:clear).');

            return self::FAILURE;
        }

        $this->info(config('app.env') === 'staging'
            ? 'Staging sozlamalari tekshiruvdan o\'tdi (production bilan bir xil xavfsizlik shartlari).'
            : 'Production sozlamalari tekshiruvdan o\'tdi.');

        return self::SUCCESS;
    }

    /**
     * Wave F: RIZQIM's own marketplace receipts (OFD_MARKETPLACE_ENABLED=true). With the switch on, new online orders
     * of the switched-on stores get no receipt from the payment provider any more, so what the receipts need is
     * checked before the application starts: an active VFM whose key file is there and belongs to the certificate
     * (OfdReadiness::platformProblems) and, on production, the real OFD (not the emulator or the test server, and no
     * emulator VFM), its https:// address and its root certificate. With the switch off nothing is asked. The emulator's own check
     * (OFD_EMULATOR_ENABLED on production) is in handle().
     *
     * A certificate that has run out is a warning here, not a refusal: the application must still start and take
     * orders (they keep the provider's receipt: MarketplaceFiscalRoute), and the alert `ofd_marketplace` is critical.
     *
     * @return list<string>
     */
    private function ofdMarketplaceProblems(): array
    {
        if (!\App\Domain\Fiscal\Ofd\OfdMarketplace::enabled()) {
            return [];
        }

        try {
            if (!Schema::hasTable('ofd_terminals')) {
                return ['OFD_MARKETPLACE_ENABLED=true, lekin ofd_terminals jadvali yo\'q — avval migratsiyalarni ishga tushiring (php artisan migrate)'];
            }
            $found = app(\App\Domain\Fiscal\Ofd\OfdReadiness::class)->platformProblems();
            $active = app(\App\Domain\Fiscal\Ofd\OfdTerminals::class)->active(\App\Domain\Fiscal\Ofd\OfdMarketplace::environment());
        } catch (\Throwable $e) {
            return ['OFD_MARKETPLACE_ENABLED=true, lekin VFM holatini tekshirib bo\'lmadi (' . class_basename($e) . ') — bazani tekshiring yoki OFD_MARKETPLACE_ENABLED=false qiling'];
        }

        $problems = [];
        foreach ($found as $code => $text) {
            if (in_array($code, ['certificate_expired', 'certificate_not_yet_valid', 'numbers_exhausted'], true)) {
                $this->warn("OGOHLANTIRISH: {$text} Yangi buyurtmalar to'lov provayderi cheki bilan ketadi.");
            } else {
                $problems[] = "OFD_MARKETPLACE_ENABLED=true — {$text}";
            }
        }

        $environment = \App\Domain\Fiscal\Ofd\OfdMarketplace::environment();
        if (config('app.env') === 'production') {
            if (!\App\Domain\Fiscal\Ofd\OfdMarketplace::isFiscal($environment)) {
                $problems[] = "OFD_MARKETPLACE_ENABLED=true, lekin OFD_MARKETPLACE_ENV=\"{$environment}\" — productionda \"production\" bo'lishi shart (emulyator va test serveri cheki fiskal emas, mijoz cheksiz qoladi)";
            }
            // The address (set, and https:// outside the emulator) is platformProblems' base_url_missing, above
            if ($active !== null && \App\Domain\Fiscal\Ofd\OfdTerminals::isEmulatorTerminal((string) $active->terminal_id)) {
                $problems[] = "OFD_MARKETPLACE_ENABLED=true, lekin faol VFM ({$active->terminal_id}) emulyator terminali — productionda OFD bergan sertifikatni o'rnating (ofd:cert:install, ofd:cert:activate)";
            }
            // The tax committee's helper API (komitent check, MXIK catalogue): https:// only
            foreach (app(\App\Domain\Fiscal\Ofd\OfdCatalogClient::class)->urlProblems() as $text) {
                $problems[] = "OFD_MARKETPLACE_ENABLED=true — {$text}";
            }
            $ca = (string) config('fiscal.ofd_marketplace.ca_file');
            if (trim($ca) === '') {
                $problems[] = 'OFD_MARKETPLACE_ENABLED=true, lekin OFD_MARKETPLACE_CA_FILE bo\'sh — OFD ildiz sertifikati (PEM) fayli yo\'lini yozing';
            } elseif (!is_file($ca) || !is_readable($ca)) {
                $problems[] = "OFD_MARKETPLACE_CA_FILE fayli topilmadi yoki o'qilmadi: {$ca}";
            }
        }

        return $problems;
    }

    /**
     * With blank keys every private channel signature (POST /api/broadcasting/auth) is an HMAC with an empty secret
     * that anyone can forge, so any socket could listen to any store's, courier's or customer's orders.
     *
     * @return list<string>
     */
    private function reverbProblems(): array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return [];
        }

        $problems = [];
        foreach (['app_id' => 'REVERB_APP_ID', 'key' => 'REVERB_APP_KEY', 'secret' => 'REVERB_APP_SECRET'] as $option => $name) {
            if (blank(config("broadcasting.connections.reverb.{$option}"))) {
                $problems[] = "BROADCAST_CONNECTION=reverb, lekin {$name} o'rnatilmagan — bo'sh kalitlar bilan istalgan kishi private kanal imzosini soxtalashtira oladi (ildiz .env ga yozing, docs/DEPLOY.md 9-bo'lim) yoki BROADCAST_CONNECTION=null qiling";
            }
        }

        if (in_array('*', (array) config('reverb.apps.apps.0.allowed_origins', []), true)) {
            // P2-33: every screen that opens the socket (docs/DEPLOY.md §9)
            $this->warn('OGOHLANTIRISH: REVERB_ALLOWED_ORIGINS=* — WebSocket istalgan saytdan ochiladi. Vergul bilan WebSocket ochadigan hamma hostlarni yozing: Mini App hosti (<domen>), hamkor paneli (panel.<domen>) va oshxona ekrani (KDS) uchun API hosti (RIZQIM_API_URL xosti, Mini App hosti bilan bir xil bo\'lsa shart emas), masalan: example.uz,panel.example.uz (docs/DEPLOY.md, 9-bo\'lim).');
        }

        return $problems;
    }

    /**
     * M4 (docs/scale/M4_DESIGN.md section 5): the application must not connect as a superuser or as the owner of the
     * tables, and the owner's password must not sit in the config cache that php-fpm reads. Refused once the roles are
     * split (DB_OWNER_USERNAME set: the backend and scheduler containers, which share DB_USERNAME with the others); an
     * install still on one role (as before M4) only gets a warning, so it keeps starting.
     *
     * @return list<string>
     */
    private function databaseRoleProblems(): array
    {
        $problems = [];
        $ownerPassword = (string) Env::get('DB_OWNER_PASSWORD', '');
        // The file php-fpm loads, whether or not this process loaded it: the owner's password as a database password
        // there (pgsql_owner filled in, or the application connecting with it), not any config value that happens to
        // be equal
        if (is_file(app()->getCachedConfigPath())) {
            try {
                $cached = require app()->getCachedConfigPath();
            } catch (\Throwable) {
                $cached = null;
            }
            $connections = is_array($cached) ? (array) ($cached['database']['connections'] ?? []) : [];
            $leaked = filled($connections[OwnerConnection::NAME]['password'] ?? null)
                || ($ownerPassword !== '' && in_array($ownerPassword, array_map(fn ($c) => is_array($c) ? ($c['password'] ?? null) : null, $connections), true));
            if ($leaked) {
                $problems[] = "Jadvallar egasining paroli (DB_OWNER_PASSWORD) bootstrap/cache/config.php ga tushgan: uni har php-fpm ishchisi o'qiydi. DB_PASSWORD egasining parolidan boshqa bo'lsin, so'ng php artisan config:clear va config:cache";
            }
        }

        try {
            $row = DB::selectOne(
                "SELECT r.rolname AS role, r.rolsuper AS super,
                        EXISTS (SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = current_schema() AND c.relowner = r.oid) AS owns,
                        CASE WHEN EXISTS (SELECT 1 FROM pg_roles WHERE rolname = ?) THEN pg_has_role(current_user, ?, 'MEMBER') ELSE false END AS member
                   FROM pg_roles r WHERE r.rolname = current_user",
                [(string) OwnerConnection::username(), (string) OwnerConnection::username()],
            );
        } catch (\Throwable $e) {
            $this->warn("OGOHLANTIRISH: ilovaning baza rolini tekshirib bo'lmadi: " . mb_substr($e->getMessage(), 0, 200));

            return $problems;
        }
        if ($row === null || !($row->super || $row->owns || $row->member)) {
            return $problems;
        }
        $what = $row->super ? 'superuser' : ($row->owns ? 'jadvallar egasi' : OwnerConnection::username() . ' roliga SET ROLE qila oladi');
        if (OwnerConnection::configured()) {
            $problems[] = "Ilova bazaga {$row->role} roli bilan ulanmoqda ({$what}): DB_USERNAME faqat ma'lumot o'qib-yozadigan rol bo'lsin (rizqim_app), jadvallar egasi esa faqat DB_OWNER_USERNAME (rizqim_owner). docs/OPERATIONS.md, «Baza rollari»";
        } else {
            $this->warn("OGOHLANTIRISH: ilova bazaga {$row->role} roli bilan ulanmoqda ({$what}): ilovadagi xato butun bazani o'zgartira oladi. Rollarni ajrating: rizqim_owner va rizqim_app (docs/OPERATIONS.md, «Baza rollari»).");
        }

        return $problems;
    }

    /**
     * M4 stage 3 (docs/scale/M4_DESIGN.md 4.3, docs/OPERATIONS.md section 24): row-level security
     * (TenantRls::setupProblems()). Always refused: a login role the policies bind. With TENANT_RLS on: a tenant role
     * that is misnamed, missing, not bound by the policies, cannot be taken, or lacks a privilege the login role has.
     * Such a setup must not start: the tills would work, unprotected (the connection's fail-open path is for a role
     * lost while running), or fail at the first sale (a missing grant). This runs before the migrations
     * (backend/docker/entrypoint.sh): tables that do not carry the policy yet are not a problem.
     *
     * @return list<string>
     */
    private function tenantRlsProblems(): array
    {
        try {
            $problems = TenantRls::setupProblems();
        } catch (\Throwable $e) {
            $what = "qator darajasidagi himoyani (RLS) tekshirib bo'lmadi: " . mb_substr((string) preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200);
            // A check that could not run is not a check that passed: with the protection switched on, not starting is
            // the safe answer. Off (and on an install with one role) nothing depends on it: a warning, as before
            if (TenantRls::enabled()) {
                return ["TENANT_RLS=1, lekin {$what}. Himoya ishlayotgani tasdiqlanmadi: bazaga ulanishni tekshirib qayta ishga tushiring (yoki TENANT_RLS=0)"];
            }
            $this->warn("OGOHLANTIRISH: {$what}");

            return [];
        }
        if ((bool) config('fleet.enabled') && !TenantRls::enabled()) {
            // A RIZQIM courier belongs to no store: the database is what stands behind the code for them
            $problems['fleet'] = "FLEET_ENABLED=1, lekin TENANT_RLS o'chiq: RIZQIM kuryerlari faqat qator darajasidagi himoya (RLS) bilan ishlaydi. TENANT_RLS=1 qiling yoki FLEET_ENABLED=0";
        }
        if (TenantRls::enabled() && $problems === []) {
            $this->info("Qator himoyasi (RLS): yoqilgan, do'kon so'rovlarining tranzaksiyalari " . TenantRls::role() . ' roli bilan ishlaydi.');
        }
        // Wave T5, reads mode: said at every start while it is on (it is off by default and costs a transaction per
        // read), and a flag that does nothing because TENANT_RLS is off is said too
        if (TenantRls::readsEnabled()) {
            $this->warn("DIQQAT: TENANT_RLS_READS=1: o'qishlar rejimi yoqilgan, tranzaksiyadan tashqaridagi o'qishlar ham " . TenantRls::role() . " roli bilan (har biri alohida qisqa tranzaksiya). Yuk o'lchovidan o'tgan bo'lishi shart (docs/OPERATIONS.md, 24-bo'lim).");
        } elseif ((bool) config('database.tenant_rls.reads', false)) {
            $this->warn("OGOHLANTIRISH: TENANT_RLS_READS=1, lekin TENANT_RLS o'chiq: o'qishlar rejimi ishlamaydi (u faqat TENANT_RLS=1 bilan birga ma'noga ega).");
        }

        return array_values($problems);
    }

    /**
     * Review C#1: on production a platform payment provider in `test` sends live Payme checkouts to the sandbox, and
     * one switched off is not offered to any store. Either may be on purpose, so a warning, not a refusal (staging may
     * test freely). The switches: control center, Tizim → To'lov tizimlari.
     */
    private function warnPaymentProviders(): void
    {
        if (config('app.env') !== 'production') {
            return;
        }

        try {
            if (!Schema::hasTable('payment_providers') || !Schema::hasColumn('payment_providers', 'mode')) {
                return;
            }
            $providers = \App\Models\PaymentProvider::query()->orderBy('id')->get(['name', 'slug', 'is_active', 'mode']);
        } catch (\Throwable) {
            return;
        }

        foreach ($providers as $provider) {
            $name = "{$provider->name} ({$provider->slug})";
            if ($provider->getAttribute('mode') === 'test') {
                $this->warn("OGOHLANTIRISH: To'lov tizimi {$name} test rejimida — platforma hisobiga to'lovlar sinov (sandbox) kassasiga ketadi. Boshqaruv markazi → Tizim → To'lov tizimlari'da \"Production\" qiling.");
            }
            if (!$provider->is_active) {
                $this->warn("OGOHLANTIRISH: To'lov tizimi {$name} o'chirilgan — hech bir ovqatxona uni taklif qilmaydi. Ataylab bo'lmasa, Tizim → To'lov tizimlari'da yoqing.");
            }
        }
    }

    /**
     * Go-live review M2: an active platform Click / Payme account missing a credential (resolved as the payments do,
     * PaymentProvider::platformCredential: Tizim → To'lov tizimlari, else .env) refuses checkout and top-ups
     * (payment_provider_unconfigured) or every webhook. Named one by one, never with a value. A warning: the team may
     * switch the provider off on purpose until its keys come.
     */
    private function warnPaymentCredentials(): void
    {
        try {
            $switch = app(\App\Services\Payment\PaymentProviderSwitch::class);
            foreach (\App\Services\Admin\System\PaymentProviders::WIRED as $provider) {
                if (!\App\Models\Store::isPaymentMethodIntegrated($provider) || !$switch->isActive($provider)) {
                    continue;
                }
                $missing = [];
                foreach (\App\Models\Store::OWN_MERCHANT_CREDENTIALS[$provider] as $key) {
                    if (\App\Models\PaymentProvider::platformCredential($provider, $key) === null) {
                        $missing[] = $key . ' (' . strtoupper("{$provider}_{$key}") . ')';
                    }
                }
                if ($missing !== []) {
                    $this->warn("OGOHLANTIRISH: To'lov tizimi {$provider}: " . implode(', ', $missing) . " o'rnatilmagan — platforma hisobiga buyurtma va balans to'ldirish rad etiladi yoki webhook rad etiladi. backend/.env ga yoki Boshqaruv markazi → Tizim → To'lov tizimlari'ga yozing (yoki tizimni o'chiring). docs/PAYMENTS_GO_LIVE.md, 2-bo'lim.");
                }
            }
        } catch (\Throwable $e) {
            $this->warn("OGOHLANTIRISH: to'lov tizimlari kalitlarini tekshirib bo'lmadi: " . mb_substr($e->getMessage(), 0, 200));
        }
    }

    /**
     * Phase 9, C0-S3: account deletion keeps a debt, a cash ban and promo uses of an erased account under a keyed
     * hash (erased_account_markers). Without ACCOUNT_DELETION_MARKER_KEY every such account fails its erasure every
     * day with nothing but a log line.
     *
     * C0-I1: asked only once customers can ask for a deletion (ACCOUNT_DELETION_ENABLED, off by default). A server
     * that has not switched it on has no request to carry out and needs no key: its deploy is not stopped. A key
     * that IS set is checked whatever the switch says (a short one is worth hearing about before the first marker).
     *
     * The customer app uses the key too (third review, M1): "not mine" leaves the old account's cash ban and promo
     * uses under it. Without the key the app works and that is not remembered: said, not refused.
     *
     * @return list<string>
     */
    private function accountDeletionProblems(): array
    {
        $markers = app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class);
        if (config('customer_app.enabled') === true && !$markers->keyConfigured()) {
            $this->warn("OGOHLANTIRISH: CUSTOMER_APP_ENABLED=true, lekin ACCOUNT_DELETION_MARKER_KEY bo'sh: mijoz ilovada «Bu hisob meniki emas» deb yangi hisob ochsa, naqd taqiqi va bir martalik promokodlar unga o'tmaydi. Kalitni yozing: openssl rand -base64 48 (docs/OPERATIONS.md, 47.1).");
        }

        return \App\Domain\Account\Deletion\Http\EnsureAccountDeletionEnabled::enabled() || $markers->keyConfigured()
            ? $markers->productionProblems()
            : [];
    }

    /**
     * Phase 9, C1-I: the page of the customer app is https://localhost inside the phone (Capacitor), so the server must
     * name that address itself. Without it the phone's own browser refuses every answer (or the socket, or the pictures)
     * and no log of the server shows it. Said, never refused: Telegram and the other apps do not depend on it.
     */
    private function warnCustomerAppAddresses(): void
    {
        if (config('customer_app.enabled') !== true) {
            return;
        }

        if (array_intersect(['*', 'https://localhost'], (array) config('cors.allowed_origins', [])) === []) {
            $this->warn("OGOHLANTIRISH: CUSTOMER_APP_ENABLED=true, lekin CORS_ALLOWED_ORIGINS da https://localhost yo'q: mijoz ilovasi serverdan hech qanday javob ololmaydi (kira olmaydi, katalog ochilmaydi). backend/.env dagi ro'yxatga vergul bilan aynan https://localhost ni qo'shing: portsiz, http emas (docs/OPERATIONS.md, 48-bo'lim).");
        }

        // The socket compares the host of the page alone
        if (config('broadcasting.default') === 'reverb'
            && array_intersect(['*', 'localhost'], (array) config('reverb.apps.apps.0.allowed_origins', [])) === []) {
            $this->warn("OGOHLANTIRISH: CUSTOMER_APP_ENABLED=true, lekin REVERB_ALLOWED_ORIGINS da localhost yo'q: ilovada buyurtma holati darhol emas, faqat so'rov bilan yangilanadi. Ro'yxatga vergul bilan localhost ni qo'shing: https:// siz (Docker'da ildizdagi .env; docs/OPERATIONS.md, 48-bo'lim).");
        }

        // The app shows pictures of the API's host only, and of those its build was told
        $originOf = static function (mixed $url): ?string {
            $parts = is_string($url) ? parse_url($url) : false;

            return empty($parts['scheme']) || empty($parts['host'])
                ? null
                : strtolower($parts['scheme'] . '://' . $parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        };
        $disk = app(\App\Services\Catalog\MenuImageService::class)->disk();
        $pictures = $originOf(config("filesystems.disks.{$disk}.url")) ?? $originOf(config("filesystems.disks.{$disk}.endpoint"));
        if ($pictures !== null && $pictures !== $originOf(config('app.url'))) {
            $this->warn("OGOHLANTIRISH: CUSTOMER_APP_ENABLED=true, rasmlar esa boshqa manzilda ({$pictures}): ilova ularni faqat yig'ish paytida shu manzil berilgan bo'lsa ko'rsatadi. GitHub'dagi CUSTOMER_APP_IMAGE_ORIGINS shu manzil ekanini tekshiring (docs/CUSTOMER_APP.md, 4-bo'lim).");
        }
    }

    /**
     * RIZQIM's field agents (docs/AGENTS.md), when switched on: their bot is their only way in, so without it nobody gets in, and
     * with the customers' token in its place a launch of the customers' bot would be good there. Without TENANT_RLS it is said, not
     * refused: no route of theirs reads a store's table but the test order, which names its store.
     *
     * @return list<string>
     */
    private function agentProblems(): array
    {
        if (!Agents::enabled()) {
            return [];
        }
        $problems = [];
        $token = trim((string) config('services.agent_telegram.bot_token'));
        if ($token === '') {
            $problems[] = "AGENTS_ENABLED=1, lekin AGENT_TELEGRAM_BOT_TOKEN o'rnatilmagan: agentlar ilovaga kira olmaydi";
        } elseif ($token === trim((string) config('services.telegram.bot_token'))) {
            $problems[] = 'AGENT_TELEGRAM_BOT_TOKEN mijozlar botining tokeni (TELEGRAM_BOT_TOKEN) bilan bir xil: agentlarga alohida bot kerak';
        }
        if (preg_match('/^[A-Za-z0-9_-]{1,256}$/', (string) config('services.agent_telegram.webhook_secret')) !== 1) {
            $problems[] = "AGENTS_ENABLED=1, lekin AGENT_TELEGRAM_WEBHOOK_SECRET o'rnatilmagan yoki unda A-Z, a-z, 0-9, \"_\" va \"-\" dan boshqa belgi bor";
        }
        if (preg_match('/^[A-Za-z0-9_]{5,32}$/', (string) config('services.agent_telegram.bot_username')) !== 1) {
            $problems[] = "AGENTS_ENABLED=1, lekin AGENT_TELEGRAM_BOT_USERNAME o'rnatilmagan yoki noto'g'ri (@ belgisisiz yoziladi): taklif havolasi shu nomdan tuziladi";
        }
        if (Agents::appUrl() === null) {
            $problems[] = "AGENTS_ENABLED=1, lekin agentlar ilovasining manzili yo'q: u TELEGRAM_WEBAPP_URL dan olinadi va https:// bilan boshlanishi kerak";
        }
        if (!TenantRls::enabled()) {
            $this->warn("OGOHLANTIRISH: AGENTS_ENABLED=1, lekin TENANT_RLS o'chiq: restoranlarning ma'lumotini agentlardan faqat ilova kodi himoya qiladi, baza emas.");
        }

        return $problems;
    }

    /**
     * The store reviewers' sign-in of the staff apps (StaffReview, docs/PLAY_CONSOLE.md): a fixed code that opens a staff
     * account. A code that is easy to guess, a phone of two apps or no store is refused; an account that is not ready is
     * said (the store's owner makes it in the panel, before or after the deploy); and that it is on is said every time.
     * No phone and no code in the output.
     *
     * @return list<string>
     */
    private function staffReviewProblems(): array
    {
        $review = app(\App\Services\Auth\StaffReview::class);
        $problems = [];
        foreach ($review->switchedOn() as $app) {
            $name = strtoupper($app) . '_APP_REVIEW_ENABLED';
            $this->warn("OGOHLANTIRISH: {$name}=true — Play tekshiruvchilari doimiy kod bilan sinov do'koniga kira oladi. Tekshiruv tugagach false qiling: ochiq sessiyalari ham shunda yopiladi (docs/PLAY_CONSOLE.md, «App access»).");
            $wrong = $review->problems($app);
            $problems = array_merge($problems, $wrong);
            if ($wrong !== []) {
                continue;
            }

            try {
                if (!$review->storeExists()) {
                    $problems[] = "STAFF_APP_REVIEW_STORE_ID: bunday do'kon yo'q";
                } elseif ($review->account($app) === null) {
                    $this->warn("OGOHLANTIRISH: {$name}=true, lekin tekshiruvchi kira olmaydi: sinov do'konida shu raqamli " . ($app === 'partner' ? 'menejer' : 'kuryer')
                        . " yo'q, yoki raqam boshqa hisobda ham bor, yoki hisobga oldin SMS yoki Telegram bilan kirilgan. Hamkor panelida shu raqam bilan yangi xodim oching.");
                }
            } catch (\Throwable $e) {
                $this->warn("OGOHLANTIRISH: {$name}: sinov hisobini tekshirib bo'lmadi: " . $e::class);
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Phase 7 (docs/PHASE7_PLAN.md Z4): the customer's delivery code is made with COURIER_CODE_KEY. A delivery is in code
     * mode only if the key was there when it was made: with one still open and no key, the key was lost, and none of
     * these deliveries can be confirmed (every try of the courier fails). Refused, in a store with the courier app on. A
     * store that only chose the code is a warning: its new deliveries ask for none until the key is set, and a store's
     * own setting must not keep the platform from starting. Before the migrations of wave K1 there is nothing to ask.
     *
     * @return list<string>
     */
    private function courierCodeProblems(): array
    {
        if (filled(config('courier.confirmation.code_key'))) {
            return [];
        }

        try {
            if (!Schema::hasTable('deliveries') || !Schema::hasTable('courier_settings') || !Schema::hasTable('features')) {
                return [];
            }
            $on = fn (int|string $storeId) => \App\Features\Features::enabledFor(\App\Features\Features::COURIER_APP, (int) $storeId);
            $code = \App\Domain\Courier\Enums\ConfirmationMode::CODE->value;
            $stuck = DB::table('deliveries')->where('confirm_mode', $code)->whereNull('ended_at')
                ->groupBy('store_id')->orderBy('store_id')->selectRaw('store_id, count(*) AS open')->pluck('open', 'store_id')
                ->filter(fn ($open, $storeId) => $on($storeId));
            $chosen = DB::table('courier_settings')->where('confirmation', $code)->orderBy('store_id')->pluck('store_id')->filter($on);
        } catch (\Throwable $e) {
            $this->warn("OGOHLANTIRISH: COURIER_CODE_KEY kerakligini tekshirib bo'lmadi: " . mb_substr($e->getMessage(), 0, 200));

            return [];
        }

        if ($stuck->isNotEmpty()) {
            return ["COURIER_CODE_KEY o'rnatilmagan, lekin {$stuck->sum()} ta ochiq yetkazish mijoz kodini kutmoqda (do'kon ID: {$stuck->keys()->implode(', ')}) — kuryerlar ularni topshira olmaydi. Avvalgi kalitni backend/.env ga qaytaring"];
        }
        if ($chosen->isNotEmpty()) {
            $this->warn("OGOHLANTIRISH: COURIER_CODE_KEY o'rnatilmagan: mijoz kodini tanlagan do'konlarda (ID: {$chosen->implode(', ')}) yetkazish kodsiz tasdiqlanadi. Kalit yarating (openssl rand -hex 32) va backend/.env ga yozing.");
        }

        return [];
    }

    /** Entering a menu from photos: switched on, but nobody could read a photo. A warning alone: menus are entered by hand. */
    private function warnMenuPhoto(): void
    {
        $problem = (bool) config('menu.photo.enabled') ? \App\Domain\MenuPhoto\MenuPhoto::problem() : null;
        if ($problem !== null) {
            $this->warn("OGOHLANTIRISH: MENU_PHOTO_ENABLED=1, lekin menyuni rasmdan kiritish ishlamaydi ({$problem}): restoranlarga ko'rinmaydi. Ildizdagi .env ni to'g'rilang (docs/MENU_PHOTO.md).");
        }
    }

    private function warnStockPhoto(): void
    {
        $problem = (bool) config('stock.photo.enabled') ? \App\Domain\StockPhoto\StockPhoto::problem() : null;
        if ($problem !== null) {
            $this->warn("OGOHLANTIRISH: STOCK_PHOTO_ENABLED=1, lekin kirimni rasmdan kiritish ishlamaydi ({$problem}): restoranlarga ko'rinmaydi. Ildizdagi .env ni to'g'rilang (docs/STOCK_PHOTO.md).");
        }
    }

    /**
     * Phase 7, K3: where the couriers are. Warnings alone: whatever is wrong here, orders, tills and couriers work, and the
     * application must start. Says nothing while tracking is switched off, and never a value.
     */
    private function warnCourierTracking(): void
    {
        if (config('courier.gps.enabled') !== true) {
            return;
        }
        $key = (string) config('courier.gps.ingest_key');
        if (strlen($key) < \App\Domain\Courier\Tracking\Gps::MIN_KEY_LENGTH) {
            $this->warn("OGOHLANTIRISH: COURIER_GPS_ENABLED=true, lekin COURIER_INGEST_KEY yo'q yoki 32 belgidan qisqa: kuryer joylashuvi o'chiq turibdi. Kalit yarating (openssl rand -hex 32) va backend/.env ga yozing.");

            return;
        }
        if (in_array($key, [(string) config('app.key'), (string) config('courier.confirmation.code_key')], true)) {
            $this->warn("OGOHLANTIRISH: COURIER_INGEST_KEY boshqa kalit bilan bir xil (APP_KEY yoki COURIER_CODE_KEY): o'ziniki bo'lsin (openssl rand -hex 32).");
        }
        $place = fn (string $connection) => [config("database.redis.{$connection}.host"), (string) config("database.redis.{$connection}.port")];
        if ($place((string) config('courier.gps.connection')) === $place('default')) {
            $this->warn("OGOHLANTIRISH: REDIS_GEO_HOST umumiy Redis'ga qaragan: kuryer nuqtalari navbat va sessiyalar bilan bitta xotirada turadi. Alohida `redis-geo` xizmatini ko'rsating.");
        }
        if (app(\App\Domain\Courier\Tracking\GeoHealth::class)->snapshot()['status'] === 'fail') {
            $this->warn("OGOHLANTIRISH: redis-geo javob bermayapti: kuryerlar xaritada ko'rinmaydi (buyurtma, kassa va smena ishlayveradi). docker compose up -d redis-geo (docs/OPERATIONS.md, 49.6).");
        }
    }

    /**
     * @return list<string>
     */
    private function accountProblems(): array
    {
        try {
            if (!Schema::hasTable('users')) {
                $this->warn('OGOHLANTIRISH: users jadvali hali yo\'q (migratsiyadan oldin) — hisob tekshiruvlari o\'tkazib yuborildi.');

                return [];
            }

            $problems = [];

            // password_verify: same check as Hash::check, but never throws on a foreign hash algorithm
            $weakAdmins = User::where('role', UserRole::SUPER_ADMIN->value)
                ->whereNotNull('password')
                ->get()
                ->filter(fn (User $admin) => password_verify(self::DEFAULT_SEED_PASSWORD, $admin->password));

            if ($weakAdmins->isNotEmpty()) {
                $problems[] = 'Super admin hisobida standart parol (' . self::DEFAULT_SEED_PASSWORD . ') turibdi: '
                    . $weakAdmins->map(fn (User $admin) => $admin->email ?? "#{$admin->id}")->implode(', ')
                    . ' — parolni darhol almashtiring';
            }

            $storelessStaff = User::whereIn('role', [UserRole::OWNER->value, UserRole::MANAGER->value, UserRole::COURIER->value])
                ->whereNull('store_id')
                ->count();

            if ($storelessStaff > 0) {
                $this->warn("OGOHLANTIRISH: {$storelessStaff} ta xodim hisobi hech qaysi do'konga biriktirilmagan (API ularni rad etadi) — php artisan user:assign-role bilan tuzating.");
            }

            return $problems;
        } catch (\Throwable $e) {
            return ['Ma\'lumotlar bazasini tekshirib bo\'lmadi: ' . $e->getMessage()];
        }
    }
}
