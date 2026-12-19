<?php

namespace Tests\Feature\CustomerReceipts;

use App\Enums\UserRole;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Wave Q1 (e-commerce law O'RQ-1173 art. 16, the new 8th paragraph): with the seller's own details the store page
 * shows how a return and a refund work. The owner writes the store's own text (stores.return_policy, audited); while
 * it is empty the platform's default text is shown and marked as the default.
 */
class SellerReturnPolicyTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        DB::table('stores')->where('id', $this->store->id)->update([
            'legal_name' => '"Lazzat Burger" MChJ',
            'tin' => '305123456',
            'bank_account' => '20208000900123456789',
            'legal_address' => 'Toshkent sh., Chilonzor t., Bunyodkor 1',
            'phone' => '+998901112233',
        ]);
    }

    private function catalogStore(): array
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/v1/catalog?store_id=' . $this->store->uuid)
            ->assertOk()
            ->json('data.store');
    }

    private function settingsPayload(array $extra = []): array
    {
        return $extra + ['is_open' => true, 'payment_settings' => ['cash' => ['enabled' => true]]];
    }

    public function test_an_empty_policy_shows_the_platform_default(): void
    {
        $default = (string) config('marketplace.default_return_policy');
        $this->assertNotSame('', trim($default));
        $this->assertStringContainsString('24 soat', $default);

        foreach ([true, false] as $readModel) {
            config(['marketplace.read_model' => $readModel]);
            $store = $this->catalogStore();

            $this->assertSame([
                'legal_name' => '"Lazzat Burger" MChJ',
                'tin' => '305123456',
                'legal_address' => 'Toshkent sh., Chilonzor t., Bunyodkor 1',
                'phone' => '+998901112233',
                'complaint_contact' => null,
                'return_policy' => $default,
                'return_policy_is_default' => true,
            ], $store['seller']);
            // Only inside `seller`; the money columns nowhere
            foreach (['return_policy', 'legal_name', 'tax_number', 'bank_account', 'legal_address', 'wallet_balance', 'debt_balance', 'commission_rate'] as $column) {
                $this->assertArrayNotHasKey($column, $store, $column);
            }
        }
    }

    public function test_the_stores_own_policy_replaces_the_default(): void
    {
        $this->store->refresh()->update(['return_policy' => "Taom sifatsiz bo'lsa 2 soat ichida qo'ng'iroq qiling: almashtirib beramiz."]);

        foreach ([true, false] as $readModel) {
            config(['marketplace.read_model' => $readModel]);
            $seller = $this->catalogStore()['seller'];
            $this->assertSame("Taom sifatsiz bo'lsa 2 soat ichida qo'ng'iroq qiling: almashtirib beramiz.", $seller['return_policy']);
            $this->assertFalse($seller['return_policy_is_default']);
        }
    }

    public function test_a_store_without_legal_details_is_still_shown(): void
    {
        DB::table('stores')->where('id', $this->store->id)->update(['legal_name' => null, 'tin' => null, 'tax_number' => null, 'legal_address' => null]);
        $this->store->refresh()->update(['description' => 'x']);

        $seller = $this->catalogStore()['seller'];
        $this->assertNull($seller['legal_name']);
        $this->assertNull($seller['tin']);
        $this->assertNull($seller['legal_address']);
        $this->assertTrue($seller['return_policy_is_default']);
    }

    public function test_the_owner_sets_the_policy_with_an_audit_entry(): void
    {
        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/owner/settings', $this->settingsPayload(['return_policy' => "  Pul 3 kun ichida qaytariladi.  "]))
            ->assertOk();

        $this->assertSame('Pul 3 kun ichida qaytariladi.', $this->store->fresh()->return_policy);
        $entry = AuditLog::where('action', 'store.seller_details_updated')->sole();
        $this->assertSame($this->owner->id, (int) $entry->user_id);
        $this->assertSame($this->store->id, (int) $entry->store_id);
        $this->assertSame(['return_policy' => null], $entry->before);
        $this->assertSame(['return_policy' => 'Pul 3 kun ichida qaytariladi.'], $entry->after);

        $settings = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/settings')->assertOk()->json('data');
        $this->assertSame('Pul 3 kun ichida qaytariladi.', $settings['return_policy']);
        $this->assertSame((string) config('marketplace.default_return_policy'), $settings['default_return_policy']);
        $this->assertSame('Pul 3 kun ichida qaytariladi.', $this->catalogStore()['seller']['return_policy']);

        // Left out: kept, no new entry. Empty: cleared, back to the default
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/settings', $this->settingsPayload())->assertOk();
        $this->assertSame('Pul 3 kun ichida qaytariladi.', $this->store->fresh()->return_policy);
        $this->assertSame(1, AuditLog::where('action', 'store.seller_details_updated')->count());

        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/settings', $this->settingsPayload(['return_policy' => '']))->assertOk();
        $this->assertNull($this->store->fresh()->return_policy);
        $this->assertSame(2, AuditLog::where('action', 'store.seller_details_updated')->count());
        $this->assertTrue($this->catalogStore()['seller']['return_policy_is_default']);
    }

    public function test_the_policy_is_validated(): void
    {
        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/owner/settings', $this->settingsPayload(['return_policy' => str_repeat('a', 2001)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['return_policy'])
            ->assertJsonPath('errors.return_policy.0', "Qaytarish shartlari ko'pi bilan 2000 belgi bo'lishi mumkin.");
        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/owner/settings', $this->settingsPayload(['return_policy' => ['a']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['return_policy']);

        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/owner/settings', $this->settingsPayload(['return_policy' => str_repeat('a', 2000)]))
            ->assertOk();
    }

    public function test_only_the_owner_changes_the_policy(): void
    {
        foreach ([$this->manager, $this->makeStaff(UserRole::CASHIER, $this->branch), $this->customer] as $user) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/v1/owner/settings', $this->settingsPayload(['return_policy' => 'Qaytarilmaydi']))
                ->assertForbidden();
        }

        $this->assertNull($this->store->fresh()->return_policy);
        $this->assertSame(0, AuditLog::where('action', 'store.seller_details_updated')->count());
    }

    #[AsSchemaOwner]
    public function test_the_migration_rolls_back_and_forward(): void
    {
        $migration = require database_path('migrations/2026_12_19_100010_add_return_policy_to_stores_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('stores', 'return_policy'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('stores', 'return_policy'));
    }
}
