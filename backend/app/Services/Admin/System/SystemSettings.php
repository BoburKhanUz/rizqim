<?php

namespace App\Services\Admin\System;

use App\Domain\Agents\Enums\AgentPayKey;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Pay\AgentPayTerms;
use App\Models\Setting;
use App\Support\SettingSecrets;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * P4-31 Tizim → Sozlamalar: the platform settings the old superadmin panel edited (the `settings` table, read by the
 * setting() helper: SMS) and, read-only, what the server's configuration says about Telegram and the app. Grouped as
 * SMS, Telegram and Umumiy; payment providers have their own tab (PaymentProviders).
 *
 * A secret (the Eskiz password, the Onlinegroup API key, the bot token...) is never answered: only whether it is set and its last 4 characters
 * (SecretMask). It is not changed with the other settings either, but replaced on its own (replaceSecret) and the
 * audit entry never holds its value. Review 17 M1: a secret is stored encrypted with APP_KEY (SettingSecrets): write()
 * encrypts it, resolve() and the setting() helper decrypt it, and the cache only holds the ciphertext.
 *
 * The value a setting has follows setting(): a row in `settings` with a non-null value wins (an empty string too: it
 * means "nothing"), then config/settings.php (.env), then the code's own default.
 *
 * The group `agents` (RIZQIM's field agents, docs/AGENTS.md) is there only while they are switched on, and none of it has a
 * default: the repository is public, and the numbers are the business's own (App\Domain\Agents\AgentSettings).
 */
final class SystemSettings
{
    /** Shown and written only while the field agents are switched on */
    private const AGENTS = 'agents';

    /** Said beside each term of the agents' pay (AgentPayTerms::changed()) */
    private const AGENTS_TERM = " Bunday haq hali hech kimga yozilmagan bo'lsa, qiymat boshidan beri hisoblanadi. Yozilgan bo'lsa, yangi qiymat keyingi oyning birinchi kunidan hisoblanadi.";

    /** The comma people write is stored as a point */
    private const PERCENT = 'regex:/^(0|[1-9]\d?)([.,]\d{1,2})?$/';

    public const GROUPS = [
        'sms' => 'SMS',
        'telegram' => 'Telegram',
        'general' => 'Umumiy',
        self::AGENTS => 'Agentlar',
    ];

    /**
     * The settings stored in the `settings` table, editable here.
     *
     * @var array<string, array{group: string, label: string, description: string, type: string, default?: string, options?: array<string, string>, rules?: list<string>}>
     */
    public const EDITABLE = [
        'sms_driver' => [
            'group' => 'sms',
            'label' => 'SMS yuborish usuli',
            'description' => "«Log» — SMS yuborilmaydi, kod faqat server jurnaliga yoziladi (sinov uchun). «Eskiz» — haqiqiy SMS; Eskiz email va paroli kiritilgan bo'lishi kerak. «Onlinegroup» — haqiqiy SMS sms.onlinegroup.uz orqali; uning API kaliti kiritilgan bo'lishi kerak.",
            'type' => 'select',
            'default' => 'log',
            'options' => ['log' => 'Log (SMS yuborilmaydi)', 'eskiz' => 'Eskiz (haqiqiy SMS)', 'onlinegroup' => 'Onlinegroup (haqiqiy SMS)'],
            'rules' => ['in:log,eskiz,onlinegroup'],
        ],
        'eskiz_email' => [
            'group' => 'sms',
            'label' => 'Eskiz email',
            'description' => 'Eskiz kabinetiga kiradigan email.',
            'type' => 'email',
            'rules' => ['email', 'max:191'],
        ],
        'eskiz_from' => [
            'group' => 'sms',
            'label' => "Jo'natuvchi nomi",
            'description' => "SMS kimdan kelgani (Eskiz tasdiqlagan nom yoki raqam). Bo'sh bo'lsa 4546.",
            'type' => 'text',
            'default' => '4546',
            'rules' => ['max:20', 'regex:/^[A-Za-z0-9 ._-]+$/'],
        ],
        'eskiz_password' => [
            'group' => 'sms',
            'label' => 'Eskiz paroli',
            'description' => "Eskiz API paroli. Faqat oxirgi 4 belgisi ko'rinadi; almashtirish alohida amal.",
            'type' => 'secret',
        ],
        'onlinegroup_api_key' => [
            'group' => 'sms',
            'label' => 'Onlinegroup API kaliti',
            'description' => "sms.onlinegroup.uz → Ilovalar sahifasida yaratilgan ilovaning kaliti (sk_..., «sms:send» ruxsati bilan). Faqat oxirgi 4 belgisi ko'rinadi; almashtirish alohida amal.",
            'type' => 'secret',
        ],
        'agents_reserve_days' => [
            'group' => self::AGENTS,
            'label' => 'Joy necha kunga band qilinadi',
            'description' => "Restoran egasi rozi bo'lgandan keyin joy shu agentda qoladigan kunlar soni. Bo'sh bo'lsa muddat yo'q. 1 dan 999 gacha butun son.",
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d{0,2}$/'],
        ],
        'agents_min_dishes' => [
            'group' => self::AGENTS,
            'label' => 'Kamida nechta taom kerak',
            'description' => "Agent joyni tekshirishga yuborishi uchun menyuda bo'lishi kerak bo'lgan taomlar soni. Bo'sh bo'lsa bittasi yetarli. 1 dan 999 gacha butun son.",
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d{0,2}$/'],
        ],
        'agents_point_radius_m' => [
            'group' => self::AGENTS,
            'label' => 'Joydan uzoqlik chegarasi, metr',
            'description' => "Agent xaritadagi nuqtadan shundan uzoqda turgan bo'lsa, tekshiruvda ogohlantirish chiqadi. Agentga aytilmaydi. Bo'sh bo'lsa ogohlantirish yo'q. 1 dan 99 999 gacha butun son.",
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d{0,4}$/'],
        ],
        'agents_pay_text' => [
            'group' => self::AGENTS,
            'label' => 'Haq haqida matn',
            'description' => "Agentlar ilovasida haq to'lash haqida ko'rinadigan gap. Bo'sh bo'lsa ilovada haq haqida hech narsa yozilmaydi.",
            'type' => 'text',
            'rules' => ['max:300'],
        ],
        'agents_office_contact' => [
            'group' => self::AGENTS,
            'label' => 'Ofis bilan aloqa',
            'description' => "Agent savol bilan murojaat qiladigan telefon raqami yoki Telegram nomi (@ bilan). Bo'sh bo'lsa ilovada ko'rinmaydi.",
            'type' => 'text',
            'rules' => ['max:64', 'regex:/^(\+998\d{9}|@[A-Za-z0-9_]{5,32})$/'],
        ],
        // What the agents' pay is worked out by: a value is counted from a month on, each change is a row of agent_pay_terms (AgentPayKey)
        'agents_opening_sum' => [
            'group' => self::AGENTS,
            'label' => "Ochilgan joy uchun haq, so'm",
            'description' => "Agent ochgan joyda kerakli mijozlar yig'ilganda bir marta yoziladigan summa. Ochilgan joy haqining uchala qiymati kiritilmaguncha bunday haq yozilmaydi. 1 dan 999 999 999 gacha butun son." . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d{0,8}$/'],
        ],
        'agents_opening_orders' => [
            'group' => self::AGENTS,
            'label' => 'Joy haqi uchun nechta mijoz kerak',
            'description' => 'Ochilgan joyda buyurtma bergan har xil mijozlar soni. Bitta mijoz yoki bitta manzil bir marta sanaladi. 1 dan 99 gacha butun son.' . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d?$/'],
        ],
        'agents_opening_days' => [
            'group' => self::AGENTS,
            'label' => "Mijozlar necha kunda yig'iladi",
            'description' => 'Joy ochilgan kundan boshlab shu kunlar ichida yetkazilgan buyurtmalar sanaladi. 1 dan 999 gacha butun son.' . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d{0,2}$/'],
        ],
        'agents_share_first' => [
            'group' => self::AGENTS,
            'label' => 'Buyurtmalardan foiz, birinchi oylarda',
            'description' => 'RIZQIM komissiyasining agentga beriladigan qismi, foizda. Foizning uchala qiymati kiritilmaguncha foiz yozilmaydi. 0 dan 99 gacha son, kasri ham mumkin.' . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => [self::PERCENT],
        ],
        'agents_share_first_months' => [
            'group' => self::AGENTS,
            'label' => 'Birinchi oylar soni',
            'description' => 'Joy ochilgandan keyin birinchi foiz shuncha oy beriladi, undan keyin keyingi foiz. 1 dan 99 gacha butun son.' . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d?$/'],
        ],
        'agents_share_later' => [
            'group' => self::AGENTS,
            'label' => 'Buyurtmalardan foiz, keyingi oylarda',
            'description' => 'Birinchi oylar tugagandan keyingi foiz. 0 dan 99 gacha son, kasri ham mumkin.' . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => [self::PERCENT],
        ],
        'agents_floor_sum' => [
            'group' => self::AGENTS,
            'label' => "Oylik kafolat, so'm",
            'description' => "Shart bajarilgan oyda agentning haqi shundan kam bo'lsa, farqini RIZQIM qo'shadi. Kafolatning uchala qiymati kiritilmaguncha kafolat yo'q. 1 dan 999 999 999 gacha butun son." . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d{0,8}$/'],
        ],
        'agents_floor_months' => [
            'group' => self::AGENTS,
            'label' => 'Kafolat necha oy beriladi',
            'description' => 'Agentning birinchi shartnomasi boshlangan kundan hisoblanadi. 1 dan 99 gacha butun son.' . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d?$/'],
        ],
        'agents_floor_places' => [
            'group' => self::AGENTS,
            'label' => 'Kafolat uchun oyda nechta joy ochiladi',
            'description' => 'Shuncha joy ochilmagan oyda kafolat berilmaydi. 1 dan 99 gacha butun son.' . self::AGENTS_TERM,
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d?$/'],
        ],
        // Read at the moment they are needed, and kept on each payout
        'agents_tax_percent' => [
            'group' => self::AGENTS,
            'label' => "Daromad solig'i, foiz",
            'description' => "Fuqarolik-huquqiy shartnoma bo'yicha agentning haqidan ushlanadi. YaTT agentlaridan ushlanmaydi. Bo'sh bo'lsa bunday agentlar bor ro'yxat tuzilmaydi. 0 dan 99 gacha son, kasri ham mumkin.",
            'type' => 'text',
            'rules' => [self::PERCENT],
        ],
        'agents_social_percent' => [
            'group' => self::AGENTS,
            'label' => 'Ijtimoiy soliq, foiz',
            'description' => "Fuqarolik-huquqiy shartnoma bo'yicha RIZQIM haq ustiga to'laydi. Bo'sh bo'lsa bunday agentlar bor ro'yxat tuzilmaydi. 0 dan 99 gacha son, kasri ham mumkin.",
            'type' => 'text',
            'rules' => [self::PERCENT],
        ],
        'agents_payday_mid' => [
            'group' => self::AGENTS,
            'label' => "Oyning birinchi yarmi uchun to'lov kuni",
            'description' => "Shu oyning qaysi kuni to'lanadi. Bo'sh bo'lsa haq oyiga bir marta to'lanadi. 16 dan 28 gacha butun son.",
            'type' => 'text',
            'rules' => ['regex:/^(1[6-9]|2[0-8])$/'],
        ],
        'agents_payday_end' => [
            'group' => self::AGENTS,
            'label' => "Oy oxiri uchun to'lov kuni",
            'description' => "Keyingi oyning qaysi kuni to'lanadi. Bo'sh bo'lsa to'lov ro'yxati tuzilmaydi. 1 dan 28 gacha butun son.",
            'type' => 'text',
            'rules' => ['regex:/^([1-9]|1\d|2[0-8])$/'],
        ],
        'agents_dispute_days' => [
            'group' => self::AGENTS,
            'label' => "E'tirozga necha kunda javob beriladi",
            'description' => "Agentga shu muddat aytiladi. Bo'sh bo'lsa ilovada muddat yozilmaydi. 1 dan 99 gacha butun son.",
            'type' => 'text',
            'rules' => ['regex:/^[1-9]\d?$/'],
        ],
    ];

    /**
     * What the server's configuration (.env) holds: shown, never edited here (a change is a deploy).
     *
     * @var array<string, array{group: string, label: string, description: string, config: string, secret: bool}>
     */
    public const SERVER = [
        'telegram_bot_token' => ['group' => 'telegram', 'label' => 'Bot tokeni', 'description' => 'RIZQIM botining tokeni (TELEGRAM_BOT_TOKEN).', 'config' => 'services.telegram.bot_token', 'secret' => true],
        'telegram_bot_username' => ['group' => 'telegram', 'label' => 'Bot nomi', 'description' => 'Bot havolalari shu nom bilan ochiladi (TELEGRAM_BOT_USERNAME).', 'config' => 'services.telegram.bot_username', 'secret' => false],
        'telegram_webapp_url' => ['group' => 'telegram', 'label' => 'Mini App manzili', 'description' => 'TELEGRAM_WEBAPP_URL.', 'config' => 'services.telegram.webapp_url', 'secret' => false],
        'telegram_webhook_secret' => ['group' => 'telegram', 'label' => 'Webhook maxfiy kaliti', 'description' => "Telegram so'rovlarini tekshirish kaliti (TELEGRAM_WEBHOOK_SECRET).", 'config' => 'services.telegram.webhook_secret', 'secret' => true],
        'telegram_superadmin_chat_id' => ['group' => 'telegram', 'label' => 'Superadmin chati', 'description' => "Platforma ogohlantirishlari shu chatga boradi (TELEGRAM_SUPERADMIN_CHAT_ID).", 'config' => 'services.telegram.superadmin_chat_id', 'secret' => true],
        'telegram_ops_chat_id' => ['group' => 'telegram', 'label' => 'Navbatchi guruhi', 'description' => "Monitoring ogohlantirishlari guruhi (TELEGRAM_OPS_CHAT_ID). Bo'sh bo'lsa superadmin chatiga boradi.", 'config' => 'services.telegram.ops_chat_id', 'secret' => true],
        'app_name' => ['group' => 'general', 'label' => 'Ilova nomi', 'description' => 'APP_NAME.', 'config' => 'app.name', 'secret' => false],
        'app_url' => ['group' => 'general', 'label' => 'Ilova manzili', 'description' => 'APP_URL.', 'config' => 'app.url', 'secret' => false],
        'app_env' => ['group' => 'general', 'label' => 'Muhit', 'description' => 'production, staging yoki local (APP_ENV).', 'config' => 'app.env', 'secret' => false],
        'app_timezone' => ['group' => 'general', 'label' => 'Server vaqt mintaqasi', 'description' => "Hisobotlar va ko'rsatkichlar Toshkent vaqti bilan hisoblanadi.", 'config' => 'app.timezone', 'secret' => false],
    ];

    /**
     * Every group with its settings, in the order above.
     *
     * @return list<array{key: string, label: string, items: list<array<string, mixed>>}>
     */
    public function groups(): array
    {
        $editable = self::editable();
        $rows = Setting::query()->whereIn('key', array_keys($editable))->get()->keyBy('key');
        $terms = self::isThere(self::AGENTS) ? AgentPayTerms::load() : null;

        $groups = [];
        foreach (array_filter(self::GROUPS, self::isThere(...), ARRAY_FILTER_USE_KEY) as $group => $label) {
            $groups[$group] = ['key' => $group, 'label' => $label, 'items' => []];
        }

        foreach ($editable as $key => $definition) {
            $groups[$definition['group']]['items'][] = $this->editableItem($key, $definition, $rows->get($key), $terms);
        }
        foreach (self::SERVER as $key => $definition) {
            $groups[$definition['group']]['items'][] = $this->serverItem($key, $definition);
        }

        return array_values($groups);
    }

    private static function isThere(string $group): bool
    {
        return $group !== self::AGENTS || Agents::enabled();
    }

    /**
     * EDITABLE without the groups of what is switched off.
     *
     * @return array<string, array{group: string, label: string, description: string, type: string, default?: string, options?: array<string, string>, rules?: list<string>}>
     */
    private static function editable(): array
    {
        return array_filter(self::EDITABLE, fn (array $definition) => self::isThere($definition['group']));
    }

    public static function isSecret(string $key): bool
    {
        return (self::EDITABLE[$key]['type'] ?? null) === 'secret';
    }

    /**
     * The validation rules of the plain (non-secret) settings, as `values.<key>`.
     *
     * @return array<string, list<string>>
     */
    public static function valueRules(): array
    {
        $rules = [];
        foreach (self::editable() as $key => $definition) {
            if ($definition['type'] !== 'secret') {
                $rules["values.{$key}"] = ['nullable', 'string', ...$definition['rules']];
            }
        }

        return $rules;
    }

    /**
     * What a refused value is called: as the screen calls it.
     *
     * @return array<string, string>
     */
    public static function valueNames(): array
    {
        $names = [];
        foreach (self::editable() as $key => $definition) {
            if ($definition['group'] === self::AGENTS) {
                $names["values.{$key}"] = "«{$definition['label']}»";
            }
        }

        return $names;
    }

    /**
     * Saves the plain settings that changed. An empty value removes the stored one (the .env value or the default
     * applies again). Switching SMS to Eskiz needs its email and password set, to Onlinegroup its API key. What the agents' pay is
     * worked out by gets a version that counts from the next month (AgentPayTerms).
     *
     * @param  array<string, string|null>  $values  key => value, already validated
     * @param  int|null  $userId  who saves them
     * @return array{before: array<string, string|null>, after: array<string, string|null>}
     */
    public function update(array $values, ?int $userId = null): array
    {
        foreach (array_keys($values) as $key) {
            if (!array_key_exists($key, self::editable())) {
                throw new SystemAdminException("Bunday sozlama yo'q: {$key}.", 'unknown_setting');
            }
            if (self::isSecret($key)) {
                throw new SystemAdminException("Maxfiy kalit bu yerda o'zgartirilmaydi: uni alohida almashtiring.", 'secret_separate');
            }
        }

        $before = [];
        $after = [];
        foreach ($values as $key => $value) {
            $value = $value === null || trim($value) === '' ? null : trim($value);
            if ($value !== null && in_array(self::PERCENT, self::EDITABLE[$key]['rules'] ?? [], true)) {
                $value = str_replace(',', '.', $value);
            }
            $current = $this->stored($key);
            if ($current === $value) {
                continue;
            }
            $before[$key] = $current;
            $after[$key] = $value;
        }

        // SMS through Eskiz (switched to now, or already) needs its email and password
        $driver = array_key_exists('sms_driver', $after) ? ($after['sms_driver'] ?? $this->resolve('sms_driver', null)[0]) : $this->effective('sms_driver');
        if ($driver === 'eskiz' && (array_key_exists('sms_driver', $after) || array_key_exists('eskiz_email', $after))) {
            $email = array_key_exists('eskiz_email', $after) ? ($after['eskiz_email'] ?? $this->resolve('eskiz_email', null)[0]) : $this->effective('eskiz_email');
            if (blank($email) || blank($this->effective('eskiz_password'))) {
                throw new SystemAdminException('Eskiz uchun avval email va parolni kiriting.', 'eskiz_not_configured');
            }
        }

        // SMS through the Onlinegroup gateway needs its API key
        if ($driver === 'onlinegroup' && array_key_exists('sms_driver', $after) && blank($this->effective('onlinegroup_api_key'))) {
            throw new SystemAdminException('Onlinegroup uchun avval API kalitini kiriting.', 'onlinegroup_not_configured');
        }

        DB::transaction(function () use ($after, $userId) {
            // First: it takes the lock of the agents' pay
            AgentPayTerms::changed($after, $userId);
            foreach ($after as $key => $value) {
                $this->write($key, $value);
            }
        });
        // Again: whoever read a setting before the commit has the old value in the cache
        foreach (array_keys($after) as $key) {
            Cache::forget("setting_{$key}");
        }

        return ['before' => $before, 'after' => $after];
    }

    /**
     * Replaces (or, with null, clears) a secret setting. Answers whether it was set before and whether anything
     * changed (clearing a value that is not stored changes nothing); never the value.
     *
     * @return array{was_configured: bool, changed: bool}
     */
    public function replaceSecret(string $key, ?string $value): array
    {
        if (!self::isSecret($key)) {
            throw new SystemAdminException("Bunday maxfiy sozlama yo'q.", 'not_found', 404);
        }

        $wasConfigured = filled($this->effective($key));

        if ($value === null && $this->stored($key) === null) {
            return ['was_configured' => $wasConfigured, 'changed' => false];
        }

        // Clearing while SMS sends through Eskiz would stop every sign-in code
        if ($value === null && $key === 'eskiz_password' && $this->effective('sms_driver') === 'eskiz') {
            throw new SystemAdminException("SMS Eskiz orqali yuborilmoqda: parolni o'chirishdan oldin SMS usulini «Log»ga o'tkazing.", 'in_use');
        }

        // Clearing the gateway's key while SMS goes through it would stop every sign-in code too
        if ($value === null && $key === 'onlinegroup_api_key' && $this->effective('sms_driver') === 'onlinegroup') {
            throw new SystemAdminException("SMS Onlinegroup orqali yuborilmoqda: kalitni o'chirishdan oldin SMS usulini «Log»ga o'tkazing.", 'in_use');
        }

        $this->write($key, $value);

        return ['was_configured' => $wasConfigured, 'changed' => true];
    }

    /**
     * The row behind a setting (created on demand, so the audit entry has a subject).
     */
    public function row(string $key): ?Setting
    {
        return Setting::query()->where('key', $key)->first();
    }

    private function write(string $key, ?string $value): void
    {
        $row = Setting::query()->firstOrNew(['key' => $key]);
        $row->value = $value !== null && self::isSecret($key) ? SettingSecrets::encrypt($value) : $value;
        $row->save();
        // The model's own `saved` hook forgets the cache too; this covers a row that did not change
        Cache::forget("setting_{$key}");
    }

    private function stored(string $key): ?string
    {
        $value = Setting::query()->where('key', $key)->value('value');

        return $value === null ? null : (string) $value;
    }

    /**
     * What setting() answers, without its cache.
     */
    private function effective(string $key): ?string
    {
        [$value] = $this->resolve($key, Setting::query()->where('key', $key)->first());

        return $value;
    }

    /**
     * @return array{0: string|null, 1: string|null} value, source (settings | env | default | null)
     */
    private function resolve(string $key, ?Setting $row): array
    {
        if ($row !== null && $row->value !== null) {
            // A secret's ciphertext is decrypted (a plain value from before the encryption migration as it is)
            return [self::isSecret($key) ? SettingSecrets::decrypt((string) $row->value) : (string) $row->value, 'settings'];
        }
        $config = config("settings.{$key}");
        if ($config !== null && $config !== '') {
            return [(string) $config, 'env'];
        }
        $default = self::EDITABLE[$key]['default'] ?? null;

        return $default !== null ? [$default, 'default'] : [null, null];
    }

    /**
     * @param  array{group: string, label: string, description: string, type: string, default?: string, options?: array<string, string>, rules?: list<string>}  $definition
     * @return array<string, mixed>
     */
    private function editableItem(string $key, array $definition, ?Setting $row, ?AgentPayTerms $terms): array
    {
        [$value, $source] = $this->resolve($key, $row);
        $secret = $definition['type'] === 'secret';
        $mask = SecretMask::describe($value);

        return [
            'key' => $key,
            'label' => $definition['label'],
            'description' => $definition['description'],
            'type' => $definition['type'],
            'editable' => true,
            'secret' => $secret,
            'value' => $secret ? null : $value,
            'configured' => $mask['configured'],
            'last4' => $secret ? $mask['last4'] : null,
            'source' => $source,
            'default' => $definition['default'] ?? null,
            'options' => isset($definition['options']) ? array_map(fn (string $option, string $label) => ['value' => $option, 'label' => $label], array_keys($definition['options']), $definition['options']) : null,
            'updated_at' => $row?->updated_at?->toIso8601String(),
            ...(($term = AgentPayKey::ofSetting($key)) !== null ? ['waits' => $terms?->waits($term)] : []),
        ];
    }

    /**
     * @param  array{group: string, label: string, description: string, config: string, secret: bool}  $definition
     * @return array<string, mixed>
     */
    private function serverItem(string $key, array $definition): array
    {
        $raw = config($definition['config']);
        $value = is_scalar($raw) && (string) $raw !== '' ? (string) $raw : null;
        $mask = SecretMask::describe($value);

        return [
            'key' => $key,
            'label' => $definition['label'],
            'description' => $definition['description'],
            'type' => $definition['secret'] ? 'secret' : 'text',
            'editable' => false,
            'secret' => $definition['secret'],
            'value' => $definition['secret'] ? null : $value,
            'configured' => $mask['configured'],
            'last4' => $definition['secret'] ? $mask['last4'] : null,
            'source' => $value !== null ? 'env' : null,
            'default' => null,
            'options' => null,
            'updated_at' => null,
        ];
    }
}
