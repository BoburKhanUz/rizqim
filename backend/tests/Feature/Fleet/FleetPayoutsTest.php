<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\Models\FleetEntry;
use App\Domain\Fleet\Models\FleetPayout;
use App\Domain\Fleet\Models\FleetPayoutEntry;
use App\Domain\Fleet\Models\FleetPayoutList;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\Attention\AttentionSource;
use App\Domain\Fleet\Payouts\FleetPayoutApprovalSource;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** Paying RIZQIM's couriers: one list a week, two people, each earning in one payout for ever (docs/BILLING.md). */
class FleetPayoutsTest extends TestCase
{
    use AdminFixtures;
    use RefreshDatabase;

    private User $ali;

    private User $vali;

    private User $maker;

    private User $approver;

    private string $makerToken;

    private string $approverToken;

    private int $rows = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fleet.enabled' => true]);
        // A Tuesday; the week before is 25..31 January
        $this->travelTo(Carbon::parse('2027-02-02 10:00', 'Asia/Tashkent'));
        $this->ali = app(FleetCouriers::class)->register('Ali', '+998931000001', '1');
        $this->vali = app(FleetCouriers::class)->register('Vali', '+998931000002', '1');
        $this->maker = $this->makeMember(PlatformRole::FINANCE);
        $this->approver = $this->makeMember(PlatformRole::FINANCE);
        $this->makerToken = $this->confirmedSession($this->maker);
        $this->approverToken = $this->confirmedSession($this->approver);
    }

    private function entry(User $courier, string $amount, string $at, string $type = FleetEntry::DELIVERY): FleetEntry
    {
        $entry = new FleetEntry(['op_id' => 'test:' . ++$this->rows, 'courier_id' => $courier->id, 'type' => $type, 'amount' => $amount]);
        $entry->created_at = Carbon::parse($at, 'Asia/Tashkent')->utc();
        $entry->save();

        return $entry;
    }

    private function make(?string $token = null): TestResponse
    {
        return $this->adminJson('POST', '/delivery/payouts', $token ?? $this->makerToken);
    }

    private function pay(int $list, User $courier, string $ref = '77-1204', ?string $token = null): TestResponse
    {
        return $this->adminJson('POST', "/delivery/payouts/{$list}/paid", $token ?? $this->makerToken, ['courier_id' => $courier->id, 'way' => 'card', 'ref' => $ref]);
    }

    public function test_a_week_is_listed_approved_by_another_and_paid(): void
    {
        $this->entry($this->ali, '10200.15', '2027-01-25 00:00');
        $this->entry($this->ali, '8500.20', '2027-01-31 23:59:59');
        $this->entry($this->ali, '100.05', '2027-01-28 12:00', FleetEntry::FAILED_TRIP);
        // From an earlier week, written after its list
        $this->entry($this->vali, '7000.00', '2027-01-20 12:00');
        // This week's: not yet
        $this->entry($this->vali, '9999.00', '2027-02-01 00:00');

        $this->adminJson('GET', '/delivery/payouts', $this->makerToken)->assertOk()
            ->assertJsonPath('data.next', ['period_from' => '2027-01-25', 'period_to' => '2027-01-31', 'couriers' => 2, 'amount' => '25800.40', 'made' => false]);

        $list = $this->make()->assertOk()->json('data');
        $this->assertSame(['2027-01-25', '2027-01-31', 'pending', '25800.40'], [$list['period_from'], $list['period_to'], $list['state'], $list['amount']]);
        $this->assertSame([['Ali', '18800.40', 2, 1], ['Vali', '7000.00', 1, 0]],
            array_map(fn (array $row) => [$row['courier']['name'], $row['amount'], $row['deliveries'], $row['failed_trips']], $list['payouts']));
        $this->assertFalse($list['can_approve']);

        // Nobody is paid before the approval, and the maker does not approve their own
        $this->pay($list['id'], $this->ali)->assertStatus(409)->assertJsonPath('code', 'not_approved');
        $this->adminJson('POST', "/delivery/payouts/{$list['id']}/approve", $this->makerToken)->assertStatus(403)->assertJsonPath('code', 'four_eyes');
        $this->adminJson('POST', "/delivery/payouts/{$list['id']}/approve", $this->approverToken)->assertOk()->assertJsonPath('data.state', 'approved')
            ->assertJsonPath('data.approved_by.name', $this->approver->name);
        // Once more from the same person: the same answer, and nothing more is recorded
        $this->adminJson('POST', "/delivery/payouts/{$list['id']}/approve", $this->approverToken)->assertOk();
        $this->adminJson('POST', "/delivery/payouts/{$list['id']}/reject", $this->approverToken, ['reason' => 'Kech qoldi'])->assertStatus(409)->assertJsonPath('code', 'list_decided');

        $paid = $this->pay($list['id'], $this->ali)->assertOk()->json('data');
        $this->assertSame(['card', '77-1204', $this->maker->name], [$paid['payouts'][0]['paid_way'], $paid['payouts'][0]['paid_ref'], $paid['payouts'][0]['paid_by']['name']]);
        $this->assertSame('18800.40', $paid['paid_amount']);
        $this->pay($list['id'], $this->ali)->assertOk();
        $this->pay($list['id'], $this->ali, '99-0001')->assertStatus(409)->assertJsonPath('code', 'already_paid');
        $this->pay($list['id'], $this->ali, '77-1204', $this->approverToken)->assertStatus(409);

        $this->assertSame(['admin.delivery.payouts.created', 'admin.delivery.payouts.approved', 'admin.delivery.payouts.paid'],
            AuditLog::query()->where('action', 'like', 'admin.delivery.%')->orderBy('id')->pluck('action')->all());
        $said = AuditLog::query()->where('action', 'like', 'admin.delivery.%')->orderBy('id')->get()->map(fn (AuditLog $log) => [$log->before, $log->after, array_intersect_key($log->payload_json ?? [], ['amount' => 1, 'couriers' => 1, 'ref' => 1])])->all();
        $this->assertSame([
            [null, ['state' => 'pending'], ['amount' => '25800.40', 'couriers' => 2]],
            [['state' => 'pending'], ['state' => 'approved'], ['amount' => '25800.40', 'couriers' => 2]],
            [['paid' => false], ['paid' => true], ['amount' => '18800.40', 'ref' => '77-1204']],
        ], $said);
        $this->assertSame(4, FleetPayoutEntry::query()->count());

        // The same week again; the next week takes what is left
        $this->make()->assertStatus(409)->assertJsonPath('code', 'list_exists')->assertJsonPath('data.list_id', $list['id']);
        $this->travelTo(Carbon::parse('2027-02-08 00:00', 'Asia/Tashkent'));
        $this->makerToken = $this->confirmedSession($this->maker);
        $this->make()->assertOk()->assertJsonPath('data.amount', '9999.00')->assertJsonPath('data.period_from', '2027-02-01')->assertJsonPath('data.period_to', '2027-02-07');
    }

    public function test_a_rejected_list_frees_its_entries(): void
    {
        $entry = $this->entry($this->ali, '5000', '2027-01-26 12:00');
        $first = $this->make()->assertOk()->json('data.id');
        $this->adminJson('POST', "/delivery/payouts/{$first}/reject", $this->approverToken)->assertStatus(422);
        // Whoever made it may take it back as well
        $this->adminJson('POST', "/delivery/payouts/{$first}/reject", $this->makerToken, ['reason' => 'Xato'])->assertOk()->assertJsonPath('data.state', 'rejected')->assertJsonPath('data.reject_reason', 'Xato');
        $this->entry($this->ali, '1000', '2027-01-27 12:00');
        $second = $this->make()->assertOk()->assertJsonPath('data.amount', '6000.00')->json('data.id');
        $this->assertNotSame($first, $second);
        $this->assertSame(1, FleetPayoutEntry::query()->where('entry_id', $entry->id)->whereNull('released_at')->count());
        $this->adminJson('GET', "/delivery/payouts/{$first}", $this->makerToken)->assertOk()->assertJsonPath('data.amount', '5000.00');
        $this->adminJson('POST', "/delivery/payouts/{$first}/approve", $this->approverToken)->assertStatus(409);
    }

    public function test_what_is_not_above_zero_is_carried_on(): void
    {
        $this->entry($this->ali, '3000', '2027-01-26 12:00');
        $this->entry($this->ali, '-3000', '2027-01-26 13:00', 'correction');
        $this->make()->assertStatus(422)->assertJsonPath('code', 'nothing_to_pay');
        $this->assertSame(0, FleetPayoutList::query()->count());
        $this->entry($this->vali, '100', '2027-01-26 12:00');
        $this->make()->assertOk()->assertJsonCount(1, 'data.payouts');
        $this->entry($this->ali, '50.10', '2027-02-03 12:00');
        $this->travelTo(Carbon::parse('2027-02-09 09:00', 'Asia/Tashkent'));
        $this->makerToken = $this->confirmedSession($this->maker);
        $this->make()->assertOk()->assertJsonPath('data.amount', '50.10');
        $this->assertSame(3, FleetPayoutEntry::query()->where('payout_id', FleetPayout::query()->where('courier_id', $this->ali->id)->sole()->id)->count());
    }

    /** The database itself refuses what no code should do. */
    public function test_the_rows_are_kept(): void
    {
        $entry = $this->entry($this->ali, '3000', '2027-01-26 12:00');
        $list = $this->make()->assertOk()->json('data.id');
        $payout = FleetPayout::query()->sole();
        $link = FleetPayoutEntry::query()->sole();
        $refused = function (callable $write) {
            try {
                DB::transaction($write);
                $this->fail('was written');
            } catch (QueryException $e) {
                $this->assertContains($e->getCode(), ['23514', '23505']);
            }
        };
        $refused(fn () => $payout->update(['amount' => '1']));
        $refused(fn () => $payout->delete());
        $refused(fn () => $link->delete());
        $refused(fn () => FleetPayoutList::query()->whereKey($list)->delete());
        $refused(fn () => FleetPayoutList::query()->whereKey($list)->update(['period_to' => '2027-01-30']));
        $refused(fn () => FleetPayoutEntry::query()->create(['payout_id' => $payout->id, 'entry_id' => $entry->id]));
        $this->adminJson('POST', "/delivery/payouts/{$list}/approve", $this->approverToken)->assertOk();
        $refused(fn () => FleetPayoutList::query()->whereKey($list)->update(['state' => 'rejected']));
        // Free again only while the list is not approved
        $refused(fn () => $link->update(['released_at' => now()]));
        $this->pay($list, $this->ali)->assertOk();
        $refused(fn () => $payout->refresh()->update(['paid_ref' => 'boshqa']));
    }

    public function test_who_may(): void
    {
        $this->entry($this->ali, '3000', '2027-01-26 12:00');
        $viewer = $this->confirmedSession($this->makeMember(PlatformRole::VIEWER));
        $this->adminJson('GET', '/delivery/payouts', $viewer)->assertOk();
        $this->make($viewer)->assertStatus(403);
        // The second factor again, as for every payout
        $this->make($this->signIn($this->makeMember(PlatformRole::FINANCE)))->assertStatus(403)->assertJsonPath('code', 'reauth_required');
        // A superadmin is no exception to two people
        $root = $this->confirmedSession($this->makeMember());
        $list = $this->make($root)->assertOk()->json('data.id');
        $this->adminJson('POST', "/delivery/payouts/{$list}/approve", $root)->assertStatus(403);
        // What others are paid is not the operator's to read, though the rest of the section is
        foreach ([PlatformRole::SALES, PlatformRole::OPERATOR] as $role) {
            $token = $this->signIn($this->makeMember($role));
            $this->adminJson('GET', '/delivery/payouts', $token)->assertStatus(403);
            $this->adminJson('GET', "/delivery/payouts/{$list}", $token)->assertStatus(403);
            $this->adminJson('GET', "/exports/delivery/payouts?list_id={$list}", $token)->assertStatus(403);
        }
        // With the right to export as well: still only with the finances
        app(\App\Services\Admin\AdminPermissionService::class)->setOverride(PlatformRole::OPERATOR, \App\Enums\AdminPermission::EXPORT, true);
        $this->adminJson('GET', "/exports/delivery/payouts?list_id={$list}", $this->signIn($this->makeMember(PlatformRole::OPERATOR)))->assertStatus(403);
    }

    public function test_the_way_and_the_number_of_the_transfer_are_asked(): void
    {
        $this->entry($this->ali, '3000', '2027-01-26 12:00');
        $list = $this->make()->json('data.id');
        $this->adminJson('POST', "/delivery/payouts/{$list}/approve", $this->approverToken)->assertOk();
        foreach ([['way' => 'cash', 'ref' => '1'], ['way' => 'card'], ['way' => 'card', 'ref' => '8600 1234 5678 9012'], ['way' => 'card', 'ref' => '8600.1234/5678_9012'], ['way' => 'bank', 'ref' => str_repeat('1', 41)]] as $body) {
            $this->adminJson('POST', "/delivery/payouts/{$list}/paid", $this->makerToken, $body + ['courier_id' => $this->ali->id])->assertStatus(422);
        }
        $this->pay($list, $this->vali)->assertStatus(404);
        $this->pay(999, $this->ali)->assertStatus(404);
    }

    /** Off: nothing is there; what was earned is still paid. */
    public function test_off_only_what_is_owed_is_reached(): void
    {
        config(['fleet.enabled' => false]);
        foreach (['/delivery/today', '/delivery/couriers', '/delivery/zones', '/delivery/payouts'] as $path) {
            $this->adminJson('GET', $path, $this->makerToken)->assertNotFound();
        }
        $this->make()->assertNotFound();
        $this->assertArrayNotHasKey('delivery', $this->adminJson('GET', '/me', $this->makerToken)->assertOk()->json('data'));

        $this->entry($this->ali, '3000', '2027-01-26 12:00');
        $this->adminJson('GET', '/delivery/payouts', $this->makerToken)->assertOk();
        $list = $this->make()->assertOk()->json('data.id');
        $this->adminJson('POST', "/delivery/payouts/{$list}/approve", $this->approverToken)->assertOk();
        $this->pay($list, $this->ali)->assertOk();
        $this->adminJson('GET', '/delivery/couriers', $this->confirmedSession($this->makeMember()))->assertNotFound();
        $this->adminJson('GET', '/me', $this->makerToken)->assertJsonPath('data.delivery', 'payouts');
        config(['fleet.enabled' => true]);
        $this->adminJson('GET', '/me', $this->makerToken)->assertJsonPath('data.delivery', 'all');
    }

    public function test_a_waiting_list_is_among_what_needs_attention(): void
    {
        $this->assertContains(FleetPayoutApprovalSource::class, array_map(fn ($source) => $source::class, iterator_to_array(app()->tagged(AttentionSource::TAG))));
        $source = app(FleetPayoutApprovalSource::class);
        $this->assertSame(['count' => 0, 'items' => []], $source->collect(5));
        $this->entry($this->ali, '3000', '2027-01-26 12:00');
        $list = $this->make()->json('data.id');
        $found = $source->collect(5);
        $this->assertSame([1, "/delivery?tab=payouts&list={$list}"], [$found['count'], $found['items'][0]->href]);
    }

    public function test_the_list_as_a_spreadsheet(): void
    {
        $this->entry($this->ali, '10200.15', '2027-01-26 12:00');
        $this->entry($this->vali, '3000', '2027-01-26 12:00');
        $list = $this->make()->json('data.id');
        $answer = $this->adminJson('GET', "/exports/delivery/payouts?list_id={$list}", $this->makerToken)->assertOk();
        /** @var \Symfony\Component\HttpFoundation\BinaryFileResponse $file */
        $file = $answer->baseResponse;
        $reader = new Reader();
        $reader->open($file->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertCount(3, $rows["To'lovlar"]);
        $this->assertSame([3000, 10200.15], array_column(array_slice($rows["To'lovlar"], 1), 4));
        $this->assertStringNotContainsString('931000001', json_encode($rows) ?: '');
        $this->adminJson('GET', '/exports/delivery/payouts', $this->makerToken)->assertStatus(422);
        $this->adminJson('GET', "/exports/delivery/payouts?list_id={$list}", $this->confirmedSession($this->makeMember(PlatformRole::VIEWER)))->assertStatus(403);
    }
}
