<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalReceiptLock;
use App\Models\FiscalReceipt;
use App\Models\FiscalReceiptRevision;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\FiscalFixtures;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * The columns that say what is known of a receipt that was not registered (2027_01_16_100100): a receipt that was sent
 * and not registered before them is one the provider may hold; the append-only history of a receipt's contents.
 */
class FiscalRefusalColumnsMigrationTest extends TestCase
{
    use FiscalFixtures;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2027_01_16_100100_add_refusal_columns_to_fiscal_receipts_table.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFiscal();
    }

    private function row(string $status, int $attempts): FiscalReceipt
    {
        return FiscalReceiptLock::outsideIssuerForTests(fn () => FiscalReceipt::create([
            'store_id' => $this->store->id, 'type' => 'sale', 'payment_form' => 'cash', 'status' => $status, 'driver' => 'sandbox',
            'idempotency_key' => 'm-' . Str::random(8), 'total' => 1000, 'lines' => [], 'payments' => [], 'attempts' => $attempts,
        ]));
    }

    #[AsSchemaOwner]
    public function test_a_receipt_that_was_sent_and_not_registered_before_may_be_at_the_provider(): void
    {
        $migration = require database_path(self::MIGRATION);
        $rows = [
            'failed' => $this->row('failed', 1),
            'half way' => $this->row('pending', 2),
            'never sent' => $this->row('pending', 0),
            'issued' => $this->row('issued', 1),
        ];

        $migration->down();
        $this->assertFalse(Schema::hasColumn('fiscal_receipts', 'may_be_registered'));
        $migration->up();

        $marked = fn () => array_map(fn (FiscalReceipt $receipt) => (bool) DB::table('fiscal_receipts')->where('id', $receipt->id)->value('may_be_registered'), $rows);
        $this->assertSame(['failed' => true, 'half way' => true, 'never sent' => false, 'issued' => false], $marked());

        // Run again after the new code has answered: a clean refusal is not taken back
        DB::table('fiscal_receipts')->where('id', $rows['failed']->id)->update(['failure_kind' => 'refused', 'may_be_registered' => false]);
        $migration->up();
        $this->assertFalse($marked()['failed']);
    }

    public function test_a_kept_content_is_never_changed_or_deleted(): void
    {
        $revision = FiscalReceiptRevision::create([
            'store_id' => $this->store->id, 'receipt_uuid' => (string) Str::uuid(), 'revision' => 0, 'lines' => [], 'vat_total' => 0,
            'driver' => 'sandbox', 'attempts' => 1, 'replaced_at' => now(),
        ]);

        foreach (['change' => fn () => $revision->update(['error' => 'x']), 'delete' => fn () => $revision->delete()] as $what => $call) {
            try {
                DB::transaction($call);
                $this->fail("{$what}: the history of a receipt was rewritten");
            } catch (QueryException $e) {
                $this->assertStringContainsString('append only', $e->getMessage(), $what);
            }
        }
        $this->assertSame(1, FiscalReceiptRevision::count());
    }
}
