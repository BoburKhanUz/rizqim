<?php

namespace Tests\Feature\Agents;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Account\Deletion\DeletionFixtures;
use Tests\TestCase;

/** The account behind an agent holds a name alone; and an owner who deletes their own account leaves no number with the agents. */
class AgentAccountTest extends TestCase
{
    use AgentFixtures;
    use DeletionFixtures;
    use RefreshDatabase;

    public function test_nothing_but_a_name_is_ever_written_to_an_agents_account(): void
    {
        $this->setUpAgents();
        $user = $this->makeAgent()->user;
        $refused = [
            ['phone' => '+998907654321'], ['telegram_id' => '777000111'], ['role' => UserRole::CUSTOMER], ['pin_hash' => 'x'], ['platform_role' => 'superadmin'],
        ];
        foreach ($refused as $change) {
            try {
                $user->refresh()->forceFill($change)->save();
                $this->fail(array_key_first($change));
            } catch (\LogicException) {
                $this->assertSame([UserRole::AGENT, null, null], [$user->refresh()->role, $user->phone, $user->telegram_id]);
            }
        }
        $user->forceFill(['name' => 'Sardor Yangi'])->save();
        $customer = $this->makeCustomer();
        $customer->forceFill(['telegram_id' => '777000111'])->save();
        $this->artisan('user:assign-role', ['telegram_id' => '777000111', 'role' => 'agent'])->assertFailed();
        $this->assertSame(UserRole::CUSTOMER, $customer->refresh()->role);
    }

    public function test_an_account_that_is_deleted_takes_its_number_from_the_agents_places(): void
    {
        $this->setUpAgents();
        $this->setUpDeletion();
        $owner = $this->smsCustomer(attributes: ['phone' => '+998935550011']);
        $mine = $this->makePlace($agent = $this->makeAgent(), ['owner_phone' => '+998935550011', 'owner_name' => 'Karim aka', 'consent_at' => now()]);
        $other = $this->makePlace($agent, ['owner_phone' => '+998935550012', 'owner_name' => 'Salim aka']);
        // Switched off in between: the rows are there all the same
        config(['agents.enabled' => false]);
        $this->askDeletion($owner);
        $this->travel($this->waitDays() + 1)->days();
        $this->runDailyJob();
        $this->assertNotNull($owner->refresh()->erased_at);
        $this->assertSame([null, null], [$mine->refresh()->owner_phone, $mine->owner_name]);
        $this->assertNotNull($mine->consent_at);
        $this->assertSame(['+998935550012', 'Salim aka'], [$other->refresh()->owner_phone, $other->owner_name]);
    }
}
