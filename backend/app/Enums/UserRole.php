<?php

namespace App\Enums;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case OWNER = 'owner';
    case MANAGER = 'manager';
    case CUSTOMER = 'customer';
    case COURIER = 'courier';
    // Restaurant floor staff (POS/KDS); what each may do is App\Services\Auth\RolePermissions
    case CASHIER = 'cashier';
    case WAITER = 'waiter';
    case COOK = 'cook';
    // P6-24: the restaurant's hostess (greets guests, keeps bookings, the waitlist and table states)
    case HOSTESS = 'hostess';
    // P4-11: a RIZQIM team member other than the superadmin (users.platform_role: operator, support, finance, sales,
    // viewer). No store-level permission, no customer features, no partner web / Mini App / POS sign-in: only the
    // admin API with its own token (App\Auth\AdminTokenGuard)
    case PLATFORM = 'platform';
    // Stage 2 of docs/PHASE8_COURIERS_PLAN.md: RIZQIM's own courier ("RIZQIM kuryeri"). No store, so not a store role: the
    // token opens /v1/fleet/courier/* and nothing else (App\Domain\Fleet\FleetWall). The person's state is fleet_couriers'
    case FLEET_COURIER = 'fleet_courier';
    // A RIZQIM field agent ("RIZQIM agenti", docs/AGENTS.md). No store, no phone and no Telegram on the account: those are the
    // `agents` row's. The token opens /v1/agents/* and nothing else (App\Domain\Agents\AgentWall)
    case AGENT = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::OWNER => 'Owner',
            self::MANAGER => 'Manager',
            self::CUSTOMER => 'Customer',
            self::COURIER => 'Courier',
            self::CASHIER => 'Cashier',
            self::WAITER => 'Waiter',
            self::COOK => 'Cook',
            self::HOSTESS => 'Hostess',
            self::PLATFORM => 'Platform team',
            self::FLEET_COURIER => 'RIZQIM courier',
            self::AGENT => 'RIZQIM agent',
        };
    }

    /**
     * Uzbek name shown to store staff (panel, API permission screens).
     */
    public function labelUz(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Superadmin',
            self::OWNER => 'Biznes egasi',
            self::MANAGER => 'Menejer',
            self::CUSTOMER => 'Mijoz',
            self::COURIER => 'Kuryer',
            self::CASHIER => 'Kassir',
            self::WAITER => 'Ofitsiant',
            self::COOK => 'Oshpaz',
            self::HOSTESS => 'Hostes',
            self::PLATFORM => 'RIZQIM jamoasi',
            self::FLEET_COURIER => 'RIZQIM kuryeri',
            self::AGENT => 'RIZQIM agenti',
        };
    }

    /**
     * Roles that only exist inside a store: such an account without a store_id is invalid.
     *
     * @return list<self>
     */
    public static function storeRoles(): array
    {
        return [self::OWNER, self::MANAGER, self::COURIER, self::CASHIER, self::WAITER, self::COOK, self::HOSTESS];
    }

    public function isStoreStaff(): bool
    {
        return in_array($this, self::storeRoles(), true);
    }

    /**
     * Roles that sign in on a paired POS/KDS terminal with a PIN.
     *
     * @return list<self>
     */
    public static function terminalRoles(): array
    {
        return [self::OWNER, self::MANAGER, self::CASHIER, self::WAITER, self::COOK, self::HOSTESS];
    }

    /**
     * Roles an owner may give to staff (never owner or super_admin).
     *
     * @return list<self>
     */
    public static function assignableStaffRoles(): array
    {
        return [self::MANAGER, self::CASHIER, self::WAITER, self::COOK, self::HOSTESS, self::COURIER];
    }

    /**
     * Seniority inside a store: staff only manage (PINs, roles) people ranked below them.
     */
    public function rank(): int
    {
        return match ($this) {
            self::SUPER_ADMIN => 100,
            self::OWNER => 50,
            self::MANAGER => 40,
            self::CASHIER, self::WAITER, self::COOK, self::HOSTESS, self::COURIER => 10,
            self::CUSTOMER, self::PLATFORM, self::FLEET_COURIER, self::AGENT => 0,
        };
    }
}
