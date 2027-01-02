<?php

namespace App\Services\Admin\Stores;

use App\Domain\Marketplace\BranchHours;
use App\Domain\Pos\Setup\FormatProfile;
use App\Enums\PaymentAccountType;
use App\Enums\StoreFormat;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Store;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * P4-22: the one way a new store is created: the store, its owner account and its main branch, in one transaction.
 * The Boshqaruv markazi's "convert an application to a store" calls it (the old superadmin wizard did too, until
 * P4-33; the legacy POST /superadmin/stores is gone since P4-25).
 *
 *  - Store: payment settings as a new store starts (cash, Click, Payme where offered), the platform's merchant
 *    account by default, no flat commission rate unless one is given (null: the per-channel policy of P4-21), status
 *    and visibility as the caller says (by default
 *    active and visible; the pipeline: pending and hidden until the application reaches `faol`).
 *  - Owner: role owner, a one-time Telegram invite token (the owner opens the bot link and the account binds to their
 *    Telegram), an optional password, and the phone vouched as the SMS login phone of the
 *    partner panel (docs/AUTH.md). The owner's own customer account may hold that phone; so may an account of theirs as an
 *    employee of another store, when the member says it is the same person (`owner_is_employee`): the SMS sign-in then asks
 *    which store, and each account sees its own alone. Another owner's or a platform account's phone is refused.
 *  - Branch "Asosiy filial": region, district, address, coordinates, delivery radius, opening hours (asked for: without them customers
 *    could order by hours nobody chose, 09:00-23:00; stores created before stay as they are). P6-11: its POS
 *    format profile from the application's `format` (FormatProfile::fromStoreFormat; none given: choyxona), with the
 *    profile's own till mode.
 * The superadmins with Telegram hear about it, with the owner's invite link (as before).
 */
class StoreProvisioner
{
    public const HOURS_REQUIRED = "Ish vaqtini kiriting: filial nechada ochiladi va nechada yopiladi (masalan 09:00 va 23:00). Kechayu kunduz ishlasa, ikkalasiga ham 00:00 yozing.";

    public function __construct(
        private readonly StaffPhoneLoginService $phones,
        private readonly TelegramMessenger $telegram,
    ) {}

    /**
     * @param  array{name: string, phone?: string|null, commission_rate?: numeric|null, payment_account_type?: string|null, payment_methods?: list<string>|null, status?: StoreStatus|string|null, is_active?: bool|null, tin?: string|null, legal_name?: string|null, owner_name: string, owner_phone: string, owner_is_employee?: bool, owner_password?: string|null, branch_region_id: int, branch_district_id: int, branch_address: string, branch_phone?: string|null, branch_lat: numeric, branch_lng: numeric, branch_radius?: numeric|null, branch_open_time?: string|null, branch_close_time?: string|null, format?: StoreFormat|string|null}  $data
     * @return array{store: Store, owner: User, branch: Branch, invite_link: string}
     *
     * @throws StoreAdminException hours_required, owner_phone_invalid, owner_phone_taken, owner_phone_employee
     */
    public function create(array $data, ?string $channel = null): array
    {
        if (BranchHours::window($data['branch_open_time'] ?? null, $data['branch_close_time'] ?? null) === null) {
            throw new StoreAdminException(self::HOURS_REQUIRED, 'hours_required');
        }
        $ownerPhone = trim((string) $data['owner_phone']);
        if (!preg_match(StaffPhoneLoginService::PHONE_PATTERN, $ownerPhone)) {
            throw new StoreAdminException("Restoran egasining telefoni +998XXXXXXXXX ko'rinishida bo'lsin.", 'owner_phone_invalid');
        }
        if (self::phoneTaken($ownerPhone, employees: false)) {
            throw new StoreAdminException("Bu telefon raqami boshqa restoran egasining yoki RIZQIM jamoasi a'zosining hisobida bor.", 'owner_phone_taken', 409);
        }
        // Said first, so that a mistyped number does not hand the store to somebody else's cashier
        if (!($data['owner_is_employee'] ?? false) && self::phoneTaken($ownerPhone)) {
            throw new StoreAdminException("Bu raqam boshqa restoran xodimining hisobida bor. Yangi restoranning egasi aynan shu odam bo'lsa, buni belgilang; bo'lmasa raqamni tekshiring.", 'owner_phone_employee', 409);
        }

        $status = $data['status'] ?? StoreStatus::ACTIVE;
        $status = $status instanceof StoreStatus ? $status : StoreStatus::from($status);

        // None given: no flat rate (written as null, whatever the column's default), so the per-channel commission
        // policy applies (P4-21: RIZQIM courier 10%, own delivery 10%, pickup 10%, hall 0%)
        $commissionRate = $data['commission_rate'] ?? null;

        $result = DB::transaction(function () use ($data, $ownerPhone, $status, $commissionRate) {
            $store = Store::create([...array_filter([
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'payment_account_type' => $data['payment_account_type'] ?? PaymentAccountType::PLATFORM_ACCOUNT->value,
                'payment_settings' => Store::initialPaymentSettings($data['payment_methods'] ?? ['cash', 'click', 'payme']),
                'status' => $status->value,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'tin' => $data['tin'] ?? null,
                'legal_name' => $data['legal_name'] ?? null,
            ], fn ($value) => $value !== null), 'commission_rate' => $commissionRate]);

            $owner = User::create(array_filter([
                'name' => $data['owner_name'],
                'password' => isset($data['owner_password']) && $data['owner_password'] !== '' ? Hash::make($data['owner_password']) : null,
                'role' => UserRole::OWNER->value,
                'store_id' => $store->id,
                'telegram_invite_token' => Str::uuid()->toString(),
            ], fn ($value) => $value !== null));
            // The platform vouches for the owner's login phone: SMS sign-in to the partner panel (docs/AUTH.md)
            $this->phones->vouch($owner, $ownerPhone);

            $branch = Branch::create([
                'store_id' => $store->id,
                'region_id' => $data['branch_region_id'],
                'district_id' => $data['branch_district_id'],
                'name' => 'Asosiy Filial',
                'address' => $data['branch_address'],
                'phone' => $data['branch_phone'] ?? null,
                'latitude' => $data['branch_lat'],
                'longitude' => $data['branch_lng'],
                'radius_km' => $data['branch_radius'] ?? 5,
                'open_time' => $data['branch_open_time'] ?? null,
                'close_time' => $data['branch_close_time'] ?? null,
                'is_active' => true,
                'pos_settings' => self::posSettingsFor($data['format'] ?? null),
            ]);

            return ['store' => $store, 'owner' => $owner->refresh(), 'branch' => $branch];
        });

        $link = self::inviteLink((string) $result['owner']->telegram_invite_token);
        $this->announce($result['store'], $result['owner'], $result['branch'], $link, $channel);

        return [...$result, 'invite_link' => $link];
    }

    /**
     * P6-11: the main branch's POS settings for the application's format: the profile and its mode (null without a
     * format: the branch reads as a choyxona).
     *
     * @return array{profile: string, modules: array<string, bool>, mode: string}|null
     */
    public static function posSettingsFor(StoreFormat|string|null $format): ?array
    {
        if ($format === null || $format === '') {
            return null;
        }
        $profile = FormatProfile::fromStoreFormat($format);

        return ['profile' => $profile->value, 'modules' => [], 'mode' => $profile->defaultMode()];
    }

    /**
     * The bot link that binds the owner's Telegram to their account (one use).
     */
    public static function inviteLink(string $token): string
    {
        $bot = (string) config('services.telegram.bot_username');

        return "https://t.me/{$bot}?start=invite_{$token}";
    }

    /**
     * A phone is taken when another staff account (not a customer) already has it; without $employees, when an owner's or a
     * platform account does.
     */
    public static function phoneTaken(string $phone, ?int $exceptUserId = null, bool $employees = true): bool
    {
        return self::holders([$phone])
            ->when(!$employees, fn ($query) => $query->where(fn ($query) => $query->whereNotNull('platform_role')
                ->orWhereNotIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::assignableStaffRoles()))))
            ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->exists();
    }

    /**
     * phoneTaken() of many at once.
     *
     * @param  list<string>  $phones
     * @return list<string> those that are taken
     */
    public static function takenPhones(array $phones): array
    {
        return array_values(self::holders($phones)->distinct()->pluck('phone')->all());
    }

    /**
     * @param  list<string>  $phones
     * @return Builder<User>
     */
    private static function holders(array $phones): Builder
    {
        return User::query()
            ->whereIn('phone', $phones)
            ->where('role', '!=', UserRole::CUSTOMER->value)
            // One phone may have a store's account and that of a RIZQIM courier (docs/PHASE8_COURIERS_PLAN.md, 11.1)
            ->where('role', '!=', UserRole::FLEET_COURIER->value);
    }

    private function announce(Store $store, User $owner, Branch $branch, string $link, ?string $channel): void
    {
        if (!$this->telegram->isConfigured()) {
            return;
        }

        $text = TelegramText::html("🏢 <b>Yangi restoran qo'shildi{channel}!</b>\n\n"
            . "Nomi: <b>{store}</b>\n"
            . "Komissiya: <b>{commission}</b>\n"
            . "Restoran egasi: <b>{owner}</b> ({phone})\n"
            . "Filial: <b>{branch}</b>\n\n"
            . "🔗 <b>Restoran egasi uchun taklif havolasi:</b>\n{link}", [
                'channel' => $channel ? " ({$channel})" : '',
                'store' => $store->name,
                'commission' => $store->commission_rate !== null ? "{$store->commission_rate}%" : "kanal bo'yicha (10/10/10/0%)",
                'owner' => $owner->name,
                'phone' => $owner->phone,
                'branch' => $branch->address,
                'link' => $link,
            ]);
        $superAdmins = User::where('role', UserRole::SUPER_ADMIN)->whereNotNull('telegram_id')->get(['id', 'telegram_id']);
        foreach ($superAdmins as $admin) {
            $this->telegram->sendMessage($admin->telegram_id, (string) $text, $text->options());
        }
    }
}
