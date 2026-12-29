<?php

namespace Tests\Feature\PosStaffPay;

use App\Domain\Staff\FormerStaff;
use App\Enums\UserRole;
use App\Models\CashMovement;
use App\Models\StaffPayStatementLine;
use App\Models\User;
use App\Services\Telegram\TelegramMessageHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Review LR (F3): somebody taken off the staff and invited back signs in to an account of its own. Where Telegram, or an
 * SMS code on both, proves that it is the same person, a period of theirs is one line; a name proves nothing.
 */
class StaffPayAfterComingBackTest extends TestCase
{
    use RefreshDatabase;
    use StaffPayFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-11-01 05:00');
        config(['services.telegram.bot_token' => null]);
        $this->setUpStaffPay();
        $this->rule(['role' => 'waiter'], [['type' => 'guarantee', 'amount' => '3000000', 'per' => 'period', 'percent' => '1', 'mode' => 'max', 'base' => 'sales']]);
        $this->waiter->forceFill(['telegram_id' => '777001', 'name' => 'Aziz'])->save();
        $this->works($this->waiter, '2026-11-02');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A moment of UTC (Tashkent is five hours ahead) */
    private function at(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'UTC'));
    }

    /** @param  array<string, mixed>  $subject */
    private function rule(array $subject, array $components): void
    {
        $this->as($this->owner, 'POST', '/owner/staff-pay/rules', $subject + ['branch_id' => $this->branch->id, 'effective_from' => '2026-11-01', 'components' => $components])->assertCreated();
    }

    private function works(User $who, string $day, string $sales = '1000000'): void
    {
        $this->paidBill($who, $this->closedShift($day, $this->cashier, "{$day} 04:00", "{$day} 16:00"), $sales);
    }

    private function remove(User $who, string $moment = '2026-11-03 04:00'): void
    {
        $this->at($moment);
        $this->as($this->owner, 'DELETE', "/owner/employees/{$who->id}")->assertOk();
    }

    /** Invited by the store's own screen, the link opened with this Telegram account */
    private function invitedBack(int $telegram, string $moment = '2026-11-05 04:00', string $role = 'waiter', string $name = 'Aziz'): User
    {
        $this->at($moment);
        $invite = User::findOrFail($this->as($this->owner, 'POST', '/owner/employees/invite', ['name' => $name, 'role' => $role, 'branch_id' => $this->branch->id])->assertSuccessful()->json('data.employee.id'));
        $handler = app(TelegramMessageHandler::class);
        (new \ReflectionMethod($handler, 'linkEmployee'))->invoke($handler, $invite, ['from' => ['id' => $telegram], 'chat' => ['type' => 'private', 'id' => $telegram]], $telegram);

        return User::where('store_id', $this->store->id)->where('telegram_id', (string) $telegram)->sole();
    }

    /** @return array<string, mixed> */
    private function statement(): array
    {
        $this->at('2026-12-02 10:00');

        return $this->as($this->owner, 'POST', '/owner/staff-pay/statements', ['branch_id' => $this->branch->id, 'date' => '2026-11-10'])->assertCreated()->json('data');
    }

    /** @return list<array{0: int, 1: string, 2: string}> */
    private function lines(array $statement): array
    {
        return array_values(array_map(fn (array $line) => [$line['user_id'], $line['role'], $line['payable']], $statement['lines']));
    }

    public function test_one_invited_back_has_one_line_and_one_guarantee(): void
    {
        $this->remove($this->waiter);
        $back = $this->invitedBack(777001);
        $this->assertNotSame($this->waiter->id, $back->id);
        $this->works($back, '2026-11-06');

        // Away on the 4th alone: 29 days of 30
        $statement = $this->statement();
        $this->assertSame([[$back->id, 'waiter', '2900000.00']], $this->lines($statement));
        $this->assertSame([2, '2000000.00'], [$statement['lines'][0]['metrics']['shifts'], $statement['lines'][0]['metrics']['sales']]);
    }

    public function test_a_day_worked_before_and_after_is_one_shift_and_what_was_given_to_either_is_taken_off(): void
    {
        $this->rule(['role' => 'cashier'], [['type' => 'shift_rate', 'amount' => '100000']]);
        $this->cashier->forceFill(['telegram_id' => '777002'])->save();
        $shift = $this->closedShift('2026-11-03', $this->cashier, '2026-11-03 03:00', '2026-11-03 04:00');
        $this->remove($this->cashier);
        $back = $this->invitedBack(777002, '2026-11-03 05:00', 'cashier', 'Lola');
        $this->closedShift('2026-11-03', $back, '2026-11-03 05:00', '2026-11-03 16:00');
        foreach ([$this->cashier, $back] as $who) {
            CashMovement::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'shift_id' => $shift->id, 'type' => 'wage', 'category' => 'advance', 'amount' => '10000', 'employee_id' => $who->id, 'created_by' => $this->manager->id]);
        }

        $lines = array_values(array_filter($this->lines($this->statement()), fn (array $line) => $line[1] === 'cashier'));
        // One shift of 100 000 on the 3rd and one of the 2nd, less 2 × 10 000
        $this->assertSame([[$back->id, 'cashier', '180000.00']], $lines);
    }

    /** The rule of the days before is the one of the account of then */
    public function test_a_rule_of_their_own_holds_for_the_days_it_was_given_for(): void
    {
        $this->rule(['user_id' => $this->waiter->id], [['type' => 'shift_rate', 'amount' => '500000']]);
        $this->rule(['role' => 'cashier'], [['type' => 'shift_rate', 'amount' => '100000']]);
        $this->remove($this->waiter);
        $back = $this->invitedBack(777001, role: 'cashier');
        $this->works($back, '2026-11-06');
        $this->assertSame([[$back->id, 'cashier', '600000.00']], $this->lines($this->withoutTheCashier($this->statement())));
    }

    /** @return array<string, mixed> */
    private function withoutTheCashier(array $statement): array
    {
        return ['lines' => array_filter($statement['lines'], fn (array $line) => $line['user_id'] !== $this->cashier->id)] + $statement;
    }

    public function test_the_correction_of_a_draft_goes_with_the_person(): void
    {
        $draft = $this->statement();
        $this->as($this->owner, 'PUT', "/owner/staff-pay/statements/{$draft['uuid']}/lines/{$draft['lines'][0]['uuid']}", ['adjustment' => '-50000', 'reason' => 'Singan idish'])->assertOk();
        $this->remove($this->waiter, '2026-12-02 11:00');
        $back = $this->invitedBack(777001, '2026-12-02 12:00');

        $again = $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$draft['uuid']}/recompute")->assertOk()->json('data');
        $this->assertSame([[$back->id, 'waiter', '2950000.00']], $this->lines($again));
        $this->assertSame(['-50000.00', 'Singan idish'], [$again['lines'][0]['adjustment'], $again['lines'][0]['adjustment_reason']]);
        $this->assertSame(1, StaffPayStatementLine::count());
    }

    public function test_a_closed_statement_keeps_the_lines_it_had(): void
    {
        $draft = $this->statement();
        $closed = $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$draft['uuid']}/close")->assertOk()->json('data');
        $this->remove($this->waiter, '2026-12-02 11:00');
        $back = $this->invitedBack(777001, '2026-12-02 12:00');
        $this->assertSame($closed['lines'], $this->as($this->owner, 'GET', "/owner/staff-pay/statements/{$draft['uuid']}")->assertOk()->json('data.lines'));

        // ... and what is unpaid on it is still theirs when they are taken off again
        $this->as($this->owner, 'GET', "/owner/employees/{$back->id}/unpaid")->assertOk()->assertJsonPath('data.statements', '3000000.00');
    }

    /** Another Azizbek with the same name, and the number a manager typed for both: two people */
    public function test_a_name_or_a_number_somebody_else_wrote_proves_nothing(): void
    {
        $this->waiter->forceFill(['phone' => '+998901112233', 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();
        $this->remove($this->waiter);
        $other = $this->invitedBack(777009);
        $other->forceFill(['phone' => '+998901112233', 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();
        $this->works($other, '2026-11-06');
        $this->assertSame([], FormerStaff::returned($this->store->id));
        $this->assertCount(2, $this->statement()['lines']);
    }

    public function test_a_number_proved_by_a_code_on_both_accounts_is_one_person_unless_telegram_says_otherwise(): void
    {
        $proved = ['phone' => '+998901112233', 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS];
        $this->waiter->forceFill(['telegram_id' => null] + $proved)->save();
        $this->remove($this->waiter);
        $back = $this->makeStaff(UserRole::WAITER, $this->branch);
        $back->forceFill(['telegram_id' => null] + $proved)->save();
        $this->assertSame([$this->waiter->id => $back->id], FormerStaff::returned($this->store->id));

        $this->waiter->fresh()->forceFill(['telegram_id' => '777001'])->save();
        $this->assertSame([$this->waiter->id => $back->id], FormerStaff::returned($this->store->id));
        $back->forceFill(['telegram_id' => '777009'])->save();
        $this->assertSame([], FormerStaff::returned($this->store->id));

        // Two seats at once with one number stay two
        $back->forceFill(['telegram_id' => null])->save();
        $this->makeStaff(UserRole::CASHIER, $this->branch)->forceFill($proved)->save();
        $this->assertSame([], FormerStaff::returned($this->store->id));
    }

    public function test_neither_another_store_nor_an_erased_account_is_put_together(): void
    {
        $this->remove($this->waiter);
        $other = $this->makeStore('Boshqa');
        $there = User::factory()->create(['store_id' => $other->id, 'role' => UserRole::WAITER, 'telegram_id' => '777001']);
        $this->assertSame([[], []], [FormerStaff::returned($this->store->id), FormerStaff::returned($other->id)]);
        $there->forceFill(['store_id' => null, 'role' => UserRole::CUSTOMER])->save();
        $this->assertSame([[], []], [FormerStaff::returned($this->store->id), FormerStaff::returned($other->id)]);

        $back = $this->invitedBack(777001);
        $this->assertSame([$this->waiter->id => $back->id], FormerStaff::returned($this->store->id));
        // As the erasure leaves the row (AccountEraser): nothing on it says who it was
        $this->waiter->fresh()->forceFill(['telegram_id' => null, 'phone' => null, 'erased_at' => now()])->save();
        $this->assertSame([], FormerStaff::returned($this->store->id));
    }
}
