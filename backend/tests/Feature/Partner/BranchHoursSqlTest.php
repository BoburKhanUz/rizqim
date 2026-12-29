<?php

namespace Tests\Feature\Partner;

use App\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * docs/OPERATIONS.md 52.1: whom to call before the release from which a branch's own hours and its `is_active` decide
 * whether customers can order. The query is read from the document itself and run on a branch of every kind it names, and
 * of every kind it must stay silent about.
 */
class BranchHoursSqlTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-15T08:00:00Z');
        $this->setUpLifecycleStore();
        DB::table('stores')->where('id', $this->store->id)->update(['open_time' => '09:00', 'close_time' => '21:00']);
    }

    private function branchOf(string $name, ?string $open = null, ?string $close = null, bool $on = true, string $status = 'active'): Branch
    {
        $branch = $this->makeBranch($this->store, $name);
        DB::table('branches')->where('id', $branch->id)->update(['open_time' => $open, 'close_time' => $close, 'is_active' => $on, 'status' => $status]);

        return $branch;
    }

    /** @return array<string, string> branch => note, in the order of the list */
    private function list(): array
    {
        $text = (string) file_get_contents(base_path('../docs/OPERATIONS.md'));
        $this->assertSame(1, preg_match('/### 52\.1\..*?BEGIN READ ONLY;\n(.*?)ROLLBACK;/s', $text, $sql));

        return array_column(array_map(fn ($row) => (array) $row, DB::select(rtrim(trim($sql[1]), ';'))), 'note', 'branch');
    }

    public function test_it_lists_every_kind_the_worst_first_and_nothing_else(): void
    {
        $this->branchOf('Boshqa vaqt', '10:00', '20:00');
        $this->branchOf('Sutka', '00:00', '00:00');
        $this->branchOf('Tungi', '18:00', '03:00');
        $this->branchOf('Qisqa', '09:00', '11:00');
        $this->branchOf('Bitta vaqt', '09:00');
        $this->branchOf("O'chirilgan", on: false);
        $this->branchOf("O'chirilgan, vaqti bilan", '09:00', '21:00', on: false);
        // Silent: without hours, with the store's, and closed by its status: that one took no order before either
        $this->branchOf('Vaqtsiz');
        $this->branchOf("Do'kon vaqti", '09:00', '21:00');
        $this->branchOf('Yopilgan', on: false, status: 'inactive');
        $this->branchOf('Vaqtincha yopiq', on: false, status: 'temporarily_closed');

        $list = $this->list();
        $this->assertSame(["O'chirilgan", "O'chirilgan, vaqti bilan", 'Bitta vaqt', 'Qisqa', 'Tungi', 'Sutka', 'Boshqa vaqt'], array_keys($list));
        $this->assertSame(['0', '0', '1', '2', '3', '4', '5'], array_values(array_map(fn (string $note) => $note[0], $list)));
        $this->assertStringContainsString("o'chirilgan filial", $list["O'chirilgan"]);
    }

    /** What the note says of such a branch: no pickup and no delivery from this release on. */
    public function test_a_switched_off_branch_it_lists_takes_no_order(): void
    {
        $this->otherBranch->update(['status' => 'inactive']); // a delivery would go to it
        $this->branch->update(['is_active' => false]);
        $this->assertArrayHasKey($this->branch->name, $this->list());

        foreach (['pickup', 'delivery'] as $type) {
            $this->app['auth']->forgetGuards();
            $order = fn () => $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', [
                'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]], 'payment_method' => 'cash', 'store_id' => $this->store->id, 'type' => $type,
                'branch_id' => $this->branch->id, 'address' => 'Amir Temur 1', 'latitude' => 41.311081, 'longitude' => 69.240562,
            ]);
            $order()->assertStatus(400);
            $this->branch->update(['is_active' => true]); // control: only the switch is in the way
            $order()->assertCreated();
            $this->branch->update(['is_active' => false]);
        }
    }
}
