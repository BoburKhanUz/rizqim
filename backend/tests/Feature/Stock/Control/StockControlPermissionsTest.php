<?php

namespace Tests\Feature\Stock\Control;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Services\Auth\PermissionService;
use App\Services\Auth\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * A3 (owner decisions 23.12.2026): stock.count (count the store room and send the count in) and stock.adjust
 * (approve or cancel a count, void a write-off, read the variance). The owner and the manager hold both by default.
 * The owner may let any staff role count; approving is a second person's check and goes to a manager only.
 */
class StockControlPermissionsTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    public function test_the_defaults_give_counting_and_approving_to_the_owner_and_the_manager_only(): void
    {
        $this->assertSame(['stock.count', 'stock.adjust'], array_map(fn (Permission $permission) => $permission->value, Permission::stockCounters()));

        foreach (Permission::stockCounters() as $permission) {
            foreach ([UserRole::OWNER, UserRole::MANAGER, UserRole::SUPER_ADMIN] as $role) {
                $this->assertContains($permission, RolePermissions::for($role), "{$role->value} / {$permission->value}");
            }
            foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK, UserRole::HOSTESS, UserRole::COURIER, UserRole::CUSTOMER] as $role) {
                $this->assertNotContains($permission, RolePermissions::for($role), "{$role->value} / {$permission->value}");
            }
        }
        // Counting opens no balance and no money: it is neither a stock reader's nor a cost reader's permission
        $this->assertSame([], array_values(array_filter(Permission::stockCounters(), fn (Permission $permission) => in_array($permission, [...Permission::stockReaders(), ...Permission::costReaders()], true))));
    }

    public function test_any_staff_role_may_be_let_to_count_but_only_a_manager_to_approve(): void
    {
        foreach (RolePermissions::overridableRoles() as $role) {
            $this->assertTrue(Permission::STOCK_COUNT->isGrantableTo($role), $role->value);
            $this->assertSame($role === UserRole::MANAGER, Permission::STOCK_ADJUST->isGrantableTo($role), $role->value);
        }
        $this->assertTrue(Permission::STOCK_COUNT->isGrantable());
        $this->assertTrue(Permission::STOCK_ADJUST->isGrantable());
        $this->assertStringContainsString('faqat menejerga', Permission::STOCK_ADJUST->notGrantableMessage());
        // The cost permissions' own refusal is as it was
        $this->assertStringContainsString('Tannarx', Permission::COSTS_VIEW->notGrantableMessage());
    }

    public function test_the_owner_grants_counting_to_a_cook_and_cannot_grant_approving_to_one(): void
    {
        $this->setUpLifecycleStore();
        $permissions = app(PermissionService::class);
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->assertFalse($permissions->has($cook, Permission::STOCK_COUNT));

        $permissions->setOverride($this->store, UserRole::COOK, Permission::STOCK_COUNT, true);
        $this->assertTrue($permissions->has($cook->fresh(), Permission::STOCK_COUNT));
        // A blind count: the grant opens neither the balances nor the approval
        $this->assertFalse($permissions->has($cook->fresh(), Permission::STOCK_VIEW));
        $this->assertFalse($permissions->has($cook->fresh(), Permission::STOCK_ADJUST));

        try {
            $permissions->setOverride($this->store, UserRole::COOK, Permission::STOCK_ADJUST, true);
            $this->fail('A cook was let to approve counts.');
        } catch (InvalidArgumentException) {
            $this->assertFalse($permissions->has($cook->fresh(), Permission::STOCK_ADJUST));
        }
        // The owner may take approving away from the managers (then only the owner approves)
        $permissions->setOverride($this->store, UserRole::MANAGER, Permission::STOCK_ADJUST, false);
        $this->assertFalse($permissions->has($this->manager->fresh(), Permission::STOCK_ADJUST));
        $this->assertTrue($permissions->has($this->manager->fresh(), Permission::STOCK_COUNT));
        $this->assertTrue($permissions->has($this->owner->fresh(), Permission::STOCK_ADJUST));
    }

    public function test_the_labels_are_uzbek(): void
    {
        $this->assertSame('Omborni sanash', Permission::STOCK_COUNT->label());
        $this->assertSame('Sanoqni tasdiqlash va tuzatish', Permission::STOCK_ADJUST->label());
        $this->assertContains('stock.count', Permission::values());
        $this->assertContains('stock.adjust', Permission::values());
    }
}
