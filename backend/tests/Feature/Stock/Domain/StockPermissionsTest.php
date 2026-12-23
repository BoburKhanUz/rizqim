<?php

namespace Tests\Feature\Stock\Domain;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Services\Auth\RolePermissions;
use Tests\TestCase;

/**
 * A2 (owner decisions 23.12.2026): stock.view and stock.manage. The owner and the manager have both by default; no
 * floor role has either, and the owner may grant both to any of them (a cook who enters the bozorlik). They open
 * quantities only: a so'm figure keeps needing a costs.* permission, which stays the manager's at most.
 */
class StockPermissionsTest extends TestCase
{
    public function test_the_defaults_give_stock_to_the_owner_and_the_manager_only(): void
    {
        $this->assertSame(['stock.view', 'stock.manage'], array_map(fn (Permission $permission) => $permission->value, Permission::stockReaders()));

        foreach (Permission::stockReaders() as $permission) {
            $this->assertContains($permission, RolePermissions::for(UserRole::OWNER));
            $this->assertContains($permission, RolePermissions::for(UserRole::MANAGER));
            $this->assertContains($permission, RolePermissions::for(UserRole::SUPER_ADMIN));
            foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK, UserRole::HOSTESS, UserRole::COURIER, UserRole::CUSTOMER] as $role) {
                $this->assertNotContains($permission, RolePermissions::for($role), "{$role->value} / {$permission->value}");
            }
        }
        // The manager's default did not start to include costs
        $this->assertSame([], array_values(array_filter(RolePermissions::for(UserRole::MANAGER), fn (Permission $permission) => in_array($permission, Permission::costReaders(), true))));
    }

    public function test_the_owner_may_grant_stock_to_any_staff_role_but_costs_to_a_manager_only(): void
    {
        foreach (RolePermissions::overridableRoles() as $role) {
            foreach (Permission::stockReaders() as $permission) {
                $this->assertTrue($permission->isGrantable());
                $this->assertTrue($permission->isGrantableTo($role), "{$role->value} / {$permission->value}");
            }
            foreach (Permission::costReaders() as $permission) {
                $this->assertSame($role === UserRole::MANAGER, $permission->isGrantableTo($role), "{$role->value} / {$permission->value}");
            }
        }
        // Holding a stock permission says nothing about money
        $this->assertFalse(Permission::roleMaySeeCosts(UserRole::COOK));
        $this->assertFalse(Permission::roleMaySeeCosts(UserRole::CASHIER));
        $this->assertSame([], array_values(array_filter(Permission::stockReaders(), fn (Permission $permission) => in_array($permission, Permission::costReaders(), true))));
    }

    public function test_the_labels_are_uzbek_and_say_that_no_price_is_shown(): void
    {
        $this->assertSame("Ombor qoldig'ini ko'rish (narxsiz)", Permission::STOCK_VIEW->label());
        $this->assertSame('Omborga kirim qilish', Permission::STOCK_MANAGE->label());
        $this->assertContains('stock.view', Permission::values());
        $this->assertContains('stock.manage', Permission::values());
    }
}
