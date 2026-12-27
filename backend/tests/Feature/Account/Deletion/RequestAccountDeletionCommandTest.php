<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 9, the third review, m4: `account-deletion:request`, support asks for a deletion on the customer's behalf.
 */
class RequestAccountDeletionCommandTest extends TestCase
{
    use DeletionFixtures;
    use RefreshDatabase;

    private const QUESTION = "Shu hisobni o'chirish so'ralsinmi? Hamma seanslari hozir yopiladi";

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpDeletion();
    }

    /** @return array<string, mixed> */
    private function args(User|int $user): array
    {
        return ['user_id' => (string) ($user instanceof User ? $user->id : $user), '--reason' => 'ariza bilan keldi', '--by' => 'operator Dilnoza, murojaat 77'];
    }

    private function assertRefused(User|int $user, string $why = ''): void
    {
        $this->artisan('account-deletion:request', $this->args($user))->expectsOutputToContain($why)->assertFailed();
        $this->assertSame(0, AccountDeletionRequest::count());
        $this->assertSame(0, AuditLog::where('action', 'account.deletion_requested')->count());
    }

    public function test_it_shows_whose_account_it_is_masked_and_asks_before_it_writes(): void
    {
        $customer = $this->smsCustomer(12000, ['name' => 'Aziz Karimov', 'phone' => '+998935557001']);
        $token = $this->tokenOf($customer);

        $this->artisan('account-deletion:request', $this->args($customer))
            ->expectsOutputToContain('A*** K***')
            ->expectsOutputToContain('+99893*****01')
            ->expectsOutputToContain("12000.00 so'm")
            ->doesntExpectOutputToContain('Karimov')
            ->doesntExpectOutputToContain('5557001')
            ->expectsConfirmation(self::QUESTION, 'no')
            ->assertFailed();
        $this->assertSame(0, AccountDeletionRequest::count());
        $this->bearerJson('GET', '/api/v1/user', $token)->assertOk();

        $this->artisan('account-deletion:request', $this->args($customer))->expectsConfirmation(self::QUESTION, 'yes')->assertSuccessful();

        $request = AccountDeletionRequest::sole();
        $this->assertSame([$customer->id, AccountDeletionRequest::VIA_ADMIN, AccountDeletionRequest::PENDING], [(int) $request->user_id, $request->via, $request->state]);
        // The same wait, every session over, nothing lost yet
        $this->assertSame($this->waitDays(), (int) round($request->requested_at->diffInDays($request->execute_after)));
        $this->bearerJson('GET', '/api/v1/user', $token)->assertStatus(401);
        $this->assertSame('12000.00', (string) DB::table('users')->where('id', $customer->id)->value('balance'));

        $entry = AuditLog::where('action', 'account.deletion_requested')->sole();
        $this->assertNull($entry->user_id, 'the customer did not do it');
        $line = json_encode($entry->getAttributes(), JSON_UNESCAPED_UNICODE);
        foreach (['ariza bilan keldi', 'operator Dilnoza, murojaat 77', 'admin'] as $told) {
            $this->assertStringContainsString($told, $line);
        }
        $this->assertStringNotContainsString('Karimov', $line);
        $this->assertStringNotContainsString('5557001', $line);

        // Asked again: said so, nothing changes; and the person can still take it back
        $this->artisan('account-deletion:request', $this->args($customer))->expectsOutputToContain("allaqachon so'ralgan")->assertSuccessful();
        $this->assertSame(1, AccountDeletionRequest::count());
        app(AccountDeletion::class)->cancel($customer);
        $this->assertSame(AccountDeletionRequest::CANCELED, $request->refresh()->state);
    }

    public function test_it_works_with_self_service_off_but_not_without_the_marker_key(): void
    {
        $customer = $this->telegramCustomer();
        config(['account_deletion.marker_key' => null]);
        $this->assertRefused($customer, 'ACCOUNT_DELETION_MARKER_KEY');

        config(['account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2), 'account_deletion.enabled' => false]);
        $this->artisan('account-deletion:request', $this->args($customer))->expectsConfirmation(self::QUESTION, 'yes')->assertSuccessful();
        $this->assertSame(1, AccountDeletionRequest::count());
    }

    public function test_nobody_at_the_prompt_means_no(): void
    {
        $customer = $this->smsCustomer();
        $this->withoutMockingConsoleOutput();
        $this->assertSame(1, Artisan::call('account-deletion:request', $this->args($customer) + ['--no-interaction' => true]));
        $this->assertSame(0, AccountDeletionRequest::count());
    }

    public function test_staff_platform_reviewer_blocked_erased_and_unknown_accounts_are_refused(): void
    {
        $supportWorker = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $supportWorker->forceFill(['platform_role' => PlatformRole::SUPPORT])->save();
        foreach ([$supportWorker, $this->makeStaff(UserRole::CASHIER), $this->courier, User::factory()->create(['role' => UserRole::SUPER_ADMIN])] as $staff) {
            $this->assertRefused($staff, 'Bu mijoz hisobi emas');
        }
        $reviewer = $this->smsCustomer();
        $reviewer->forceFill(['is_app_review' => true])->save();
        $this->assertRefused($reviewer, 'Bu mijoz hisobi emas');

        $blocked = $this->smsCustomer();
        DB::table('users')->where('id', $blocked->id)->update(['blocked_at' => now()]);
        $this->assertRefused($blocked, 'bloklangan');

        $erased = $this->smsCustomer();
        DB::table('users')->where('id', $erased->id)->update(['erased_at' => now()]);
        $this->assertRefused($erased, "Bunday hisob yo'q");
        $this->assertRefused(999999999, "Bunday hisob yo'q");
    }

    public function test_an_open_order_holds_it_and_the_reason_and_the_name_are_required(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->makeOrder(OrderStatus::PREPARING, ['user_id' => $customer->id]);
        $this->assertRefused($customer);
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::DELIVERED->value]);

        foreach (['--reason', '--by'] as $missing) {
            $args = $this->args($customer);
            unset($args[$missing]);
            $this->artisan('account-deletion:request', $args)->expectsOutputToContain('--reason va --by shart')->assertFailed();
        }
        $this->assertSame(0, AccountDeletionRequest::count());
    }

    /** Keshbek that arrives between the question and the answer is not given up unseen */
    public function test_keshbek_that_arrives_after_the_question_stops_it(): void
    {
        $customer = $this->smsCustomer(0);
        $reads = 0;
        DB::listen(function ($query) use (&$reads, $customer) {
            if (str_contains($query->sql, 'select "balance" from "users"') && ++$reads === 1) {
                DB::table('users')->where('id', $customer->id)->update(['balance' => 7000]);
            }
        });
        $this->artisan('account-deletion:request', $this->args($customer))->expectsConfirmation(self::QUESTION, 'yes')->assertFailed();
        $this->assertSame(0, AccountDeletionRequest::count());
    }
}
