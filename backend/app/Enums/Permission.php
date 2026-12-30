<?php

namespace App\Enums;

/**
 * What a store staff member may do. Each role gets a default set (App\Services\Auth\RolePermissions) that an owner can
 * adjust per store (role_permission_overrides); App\Services\Auth\PermissionService resolves the effective set, and the
 * Gate answers `$user->can('orders.cancel', $order)` with it (branch scoping included).
 */
enum Permission: string
{
    case ORDERS_VIEW = 'orders.view';
    case ORDERS_MANAGE = 'orders.manage';
    case ORDERS_CANCEL = 'orders.cancel';
    case ORDERS_DISCOUNT = 'orders.discount';
    case ORDERS_VOID_ITEM = 'orders.void_item';
    case ORDERS_ASSIGN_COURIER = 'orders.assign_courier';
    case ORDERS_REFUND = 'orders.refund';
    case KITCHEN_MANAGE = 'kitchen.manage';
    case DELIVERIES_MANAGE = 'deliveries.manage';
    case TABLES_MANAGE = 'tables.manage';
    case MENU_VIEW = 'menu.view';
    case MENU_MANAGE = 'menu.manage';
    case STOPLIST_MANAGE = 'stoplist.manage';
    // P1-21: open, top up and close batches (kazan stock) of a branch
    case BATCHES_MANAGE = 'batches.manage';
    case STAFF_VIEW = 'staff.view';
    case STAFF_MANAGE = 'staff.manage';
    case STAFF_PIN = 'staff.pin';
    case DEVICES_VIEW = 'devices.view';
    case DEVICES_MANAGE = 'devices.manage';
    case REPORTS_VIEW = 'reports.view';
    case FINANCE_VIEW = 'finance.view';
    case FINANCE_MANAGE = 'finance.manage';
    case SETTINGS_MANAGE = 'settings.manage';
    // P1-24: draw delivery zones and set their prices
    case ZONES_MANAGE = 'zones.manage';
    case AUDIT_VIEW = 'audit.view';
    case PERMISSIONS_MANAGE = 'permissions.manage';
    case POS_OPEN_SHIFT = 'pos.open_shift';
    case POS_CLOSE_SHIFT = 'pos.close_shift';
    case POS_CASH_IN_OUT = 'pos.cash_in_out';
    case POS_TAKE_PAYMENT = 'pos.take_payment';
    case POS_REPRINT_BILL = 'pos.reprint_bill';
    // P2-12: edit branches (address, location, working hours, open/closed); a branch-bound manager only their own
    case BRANCHES_MANAGE = 'branches.manage';
    // P3-17: bookings (rooms, deposits, pre-orders) and customer accounts (nasiya)
    case BOOKINGS_MANAGE = 'bookings.manage';
    case CUSTOMER_ACCOUNTS_MANAGE = 'customer_accounts.manage';
    // P3-18: refund a closed POS order's payment within the shift (refund receipt, cash out of the till)
    case POS_REFUND = 'pos.refund';
    // P6-24: move an open table to another waiter (the old waiter is told, the change is audited)
    case ORDERS_TRANSFER = 'orders.transfer';
    // P6-24/P6-26: the hostess' desk: table bookings, table states (free/occupied/needs cleaning) and the waitlist
    case HOSTESS_MANAGE = 'hostess.manage';
    // P6-22/P6-23 (J2, J3 add their cases below this line): tips.manage, staff_pay.view, staff_pay.manage
    // P6-23: staff pay (wage rules, work sessions, pay statements): see, and set / close / mark paid
    case STAFF_PAY_VIEW = 'staff_pay.view';
    case STAFF_PAY_MANAGE = 'staff_pay.manage';
    // P6-22: tips (choy puli): correct a recorded tip with a reason, compute and close the tip pool's split
    case TIPS_MANAGE = 'tips.manage';
    // P6-43: gift certificates and vouchers: block, correct and see the liability report (selling and redeeming at the
    // till is pos.take_payment)
    case VOUCHERS_MANAGE = 'vouchers.manage';
    // P6-51..P6-54: banquet events, packages and the payment schedule (taking a scheduled payment at the till is
    // pos.take_payment, the reports reports.view)
    case BANQUETS_MANAGE = 'banquets.manage';
    // A1 (tannarx kartasi): see cost, margin and profit; set ingredient prices and write recipes (manage implies view).
    // Cost is sensitive: the owner has both; nobody else by default (RolePermissions), an owner may grant either one
    case COSTS_VIEW = 'costs.view';
    case COSTS_MANAGE = 'costs.manage';
    // A2 (ombor daftari): see the stock balances and movements of one's branch (quantities only), and enter stock-in
    // (manage implies view). A so'm figure still needs a costs.* permission and the owner's or a manager's role
    case STOCK_VIEW = 'stock.view';
    case STOCK_MANAGE = 'stock.manage';
    // A3 (nazorat, owner decisions 23.12.2026): stock.count enters and submits a stock count of one's branch (blind:
    // it opens no balance); stock.adjust approves or cancels a count, voids a write-off and reads the variance.
    // Thresholds and write-offs are stock.manage. stock.adjust is the owner's and a manager's only
    case STOCK_COUNT = 'stock.count';
    case STOCK_ADJUST = 'stock.adjust';
    // Phase 7, K2: the couriers' cash without a till: receive, pay out, correct, write off; hand food over above the limit.
    // At the till it is pos.cash_in_out. Whoever holds it has no cash limit of their own, so never a courier
    case COURIER_CASH_MANAGE = 'courier_cash.manage';

    public function label(): string
    {
        return match ($this) {
            self::ORDERS_VIEW => "Buyurtmalarni ko'rish",
            self::ORDERS_MANAGE => 'Buyurtma yaratish va holatini o\'zgartirish',
            self::ORDERS_CANCEL => 'Buyurtmani bekor qilish yoki rad etish',
            self::ORDERS_DISCOUNT => 'Chegirma berish',
            self::ORDERS_VOID_ITEM => "Taomni chekdan o'chirish",
            self::ORDERS_ASSIGN_COURIER => 'Kuryer biriktirish',
            self::ORDERS_REFUND => 'Pulni qaytarish',
            self::KITCHEN_MANAGE => 'Oshxona ekrani: "tayyor" belgilash',
            self::DELIVERIES_MANAGE => 'Yetkazib berish (kuryer)',
            self::TABLES_MANAGE => 'Stollarni boshqarish',
            self::MENU_VIEW => "Menyuni ko'rish",
            self::MENU_MANAGE => 'Menyu va narxlarni tahrirlash',
            self::STOPLIST_MANAGE => 'Stop-list (tugadi belgisi)',
            self::BATCHES_MANAGE => 'Qozon qoldig\'i',
            self::STAFF_VIEW => "Xodimlarni ko'rish",
            self::STAFF_MANAGE => 'Xodimlar va lavozimlarni boshqarish',
            self::STAFF_PIN => "Xodim PIN kodini o'rnatish",
            self::DEVICES_VIEW => "Qurilmalarni ko'rish",
            self::DEVICES_MANAGE => 'Qurilmalarni ulash va o\'chirish',
            self::REPORTS_VIEW => 'Hisobotlar',
            self::FINANCE_VIEW => "Moliyani ko'rish",
            self::FINANCE_MANAGE => "Pul yechish va to'ldirish",
            self::SETTINGS_MANAGE => "Restoran sozlamalari",
            self::ZONES_MANAGE => 'Yetkazib berish hududlari va narxlari',
            self::AUDIT_VIEW => 'Harakatlar jurnali',
            self::PERMISSIONS_MANAGE => "Ruxsatlarni o'zgartirish",
            self::POS_OPEN_SHIFT => 'Smenani ochish',
            self::POS_CLOSE_SHIFT => 'Smenani yopish',
            self::POS_CASH_IN_OUT => 'Kassaga pul kiritish va chiqarish',
            self::POS_TAKE_PAYMENT => "To'lov qabul qilish",
            self::POS_REPRINT_BILL => 'Schyotni qayta chiqarish',
            self::BRANCHES_MANAGE => 'Filiallar va ish vaqti', // P2-12
            self::BOOKINGS_MANAGE => 'Bron, zaklad va oldindan buyurtma', // P3-17
            self::CUSTOMER_ACCOUNTS_MANAGE => 'Nasiya hisoblari', // P3-17
            self::POS_REFUND => "Smena ichida pulni qaytarish", // P3-18
            self::ORDERS_TRANSFER => "Stolni boshqa ofitsiantga o'tkazish", // P6-24
            self::HOSTESS_MANAGE => "Hostes: stol broni, stol holati va kutish ro'yxati", // P6-24/P6-26
            self::STAFF_PAY_VIEW => "Ish haqi hisob-kitobini ko'rish", // P6-23
            self::STAFF_PAY_MANAGE => "Ish haqi qoidalari va hisob-kitob", // P6-23
            self::TIPS_MANAGE => "Choy pulini tuzatish va umumiy choy pulini bo'lish", // P6-22
            self::VOUCHERS_MANAGE => "Sovg'a sertifikatlari va vaucherlar", // P6-43
            self::BANQUETS_MANAGE => "Tadbirlar, banket paketlari va to'lov jadvali", // P6-51
            self::COSTS_VIEW => "Tannarx va foydani ko'rish", // A1
            self::COSTS_MANAGE => 'Masalliq narxi va retseptlar', // A1
            self::STOCK_VIEW => "Ombor qoldig'ini ko'rish (narxsiz)", // A2
            self::STOCK_MANAGE => 'Omborga kirim qilish', // A2
            self::STOCK_COUNT => 'Omborni sanash', // A3
            self::STOCK_ADJUST => 'Sanoqni tasdiqlash va tuzatish', // A3
            self::COURIER_CASH_MANAGE => 'Kuryerlar puli: qabul qilish, qaytarish, tuzatish', // K2
        };
    }

    /**
     * Whether an owner may grant it to another role through a per-store override. Money leaving the platform, the
     * store's settings, staff/role management, the audit log and the permission screen itself stay with the owner.
     */
    public function isGrantable(): bool
    {
        return !in_array($this, [
            self::ORDERS_REFUND,
            self::FINANCE_MANAGE,
            self::SETTINGS_MANAGE,
            self::ZONES_MANAGE,
            self::STAFF_MANAGE,
            self::AUDIT_VIEW,
            self::PERMISSIONS_MANAGE,
        ], true);
    }

    /**
     * Whether an owner may grant it to THIS role. What a dish costs and what the store earns are the owner's: the two
     * cost permissions go to a manager only, never to the floor (cashier, waiter, cook, hostess, courier), whose
     * routes and reports refuse a cost whatever the store's overrides say (owner decision 22.12.2026).
     */
    public function isGrantableTo(UserRole $role): bool
    {
        if (!$this->isGrantable()) {
            return false;
        }

        // K2: nobody receives their own cash, and a courier who holds it would carry the store's money without a limit
        if ($this === self::COURIER_CASH_MANAGE) {
            return $role !== UserRole::COURIER;
        }

        // A3 (owner decision 1, 23.12.2026): approving a stock count is a second person's check on whoever counted;
        // it goes to a manager only, never to the floor that counts
        return (!in_array($this, self::costReaders(), true) && $this !== self::STOCK_ADJUST) || $role === UserRole::MANAGER;
    }

    /** The Uzbek refusal for a grant that isGrantableTo() forbids. */
    public function notGrantableMessage(): string
    {
        if ($this === self::STOCK_ADJUST) {
            return "Sanoqni tasdiqlash ruxsati faqat menejerga beriladi: sanagan xodim o'z sanog'ini o'zi tasdiqlamaydi.";
        }

        if ($this === self::COURIER_CASH_MANAGE) {
            return "Kuryerlar puli ruxsati kuryerga berilmaydi: kuryer o'z pulini o'zi qabul qilmaydi.";
        }

        return in_array($this, self::costReaders(), true)
            ? "Tannarx va foyda ruxsati faqat menejerga beriladi: kassir, ofitsiant, oshpaz, hostes va kuryer tannarxni ko'rmaydi."
            : "Bu ruxsatni faqat restoran egasi bajaradi.";
    }

    /**
     * A1: who may see a cost figure at all, once they hold a cost permission: the store's owner and a manager (the
     * routes' `role:owner,manager`). A floor role never does, even with an override row that says so.
     */
    public static function roleMaySeeCosts(?UserRole $role): bool
    {
        return in_array($role, [UserRole::OWNER, UserRole::MANAGER], true);
    }

    /**
     * A1: the permissions that let somebody read cost figures (costs.manage implies reading).
     *
     * @return list<self>
     */
    public static function costReaders(): array
    {
        return [self::COSTS_VIEW, self::COSTS_MANAGE];
    }

    /**
     * A2: the permissions that let somebody read stock quantities (stock.manage implies reading). Quantities only:
     * a price, an average or an amount is shown to those of roleMaySeeCosts() who hold one of costReaders().
     *
     * @return list<self>
     */
    public static function stockReaders(): array
    {
        return [self::STOCK_VIEW, self::STOCK_MANAGE];
    }

    /**
     * A3: the permissions that open the stock count pages. stock.count alone is a BLIND count: the person types what
     * is on the shelf and is shown no balance, no expected quantity and no difference; those need stock.adjust.
     *
     * @return list<self>
     */
    public static function stockCounters(): array
    {
        return [self::STOCK_COUNT, self::STOCK_ADJUST];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission) => $permission->value, self::cases());
    }
}
