<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** "Tuzatish": the only money a person writes. */
class AgentPayCorrectionsTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOffice;
    use RefreshDatabase;

    private Agent $ali;

    private User $finance;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayOffice();
        // The 1st in Tashkent, still February in UTC
        $this->travelTo(Carbon::parse('2027-03-01 03:00', 'Asia/Tashkent'));
        $this->ali = $this->makeAgent(name: 'Ali Agent');
        $this->finance = $this->makeMember(PlatformRole::FINANCE);
        $this->token = $this->confirmedSession($this->finance);
    }

    private function correct(array $data = [], ?string $key = null, ?string $token = null, ?Agent $agent = null): \Illuminate\Testing\TestResponse
    {
        return $this->payJson('/agents/' . ($agent ?? $this->ali)->id . '/pay/corrections', $token ?? $this->token, $data + ['amount' => '2500', 'reason' => 'Uchta buyurtma yozilmagan edi'], $key);
    }

    public function test_a_correction_is_an_entry_for_the_next_list(): void
    {
        AgentContract::assertAnswers('admin.agent_corrected.409.no_contract', $this->correct());
        $contract = $this->makeContract($this->ali, ['ends_on' => '2027-02-10']);
        $place = $this->makePlace($this->ali, ['name' => 'Namuna kafesi']);

        $answer = $this->correct(['place_uuid' => strtoupper($place->uuid)]);
        AgentContract::assertAnswers('admin.agent_corrected', $answer);
        $this->assertSame(['2500.00', '2027-03-01', '2027-03', 'Namuna kafesi', $this->finance->id, null],
            [$answer->json('data.entry.amount'), $answer->json('data.entry.earned_on'), $answer->json('data.entry.month'), $answer->json('data.entry.place.name'), $answer->json('data.entry.by.id'), $answer->json('data.entry.list_id')]);
        $entry = AgentEntry::query()->sole();
        $this->assertSame([$contract->id, 'Uchta buyurtma yozilmagan edi', null, '2027-03-01'], [$entry->contract_id, $entry->reason, $entry->dispute_id, $entry->counts_to], 'the last contract, over by now');
        $this->assertSame('-7777.00', $this->correct(['amount' => -7777])->assertCreated()->json('data.entry.amount'));

        $log = AuditLog::query()->where('action', 'admin.agents.pay_corrected')->orderBy('id')->get();
        $this->assertSame([2, '2500.00', $this->ali->id, 'Uchta buyurtma yozilmagan edi'], [$log->count(), $log[0]->payload_json['amount'], $log[0]->payload_json['agent_id'], $log[0]->payload_json['reason']]);
    }

    public function test_the_same_key_writes_once(): void
    {
        $this->makeContract($this->ali);
        // As long as a key may be
        $key = str_repeat('k', 255);
        $id = $this->correct(key: $key)->assertCreated()->json('data.entry.id');
        $this->correct(key: $key)->assertCreated()->assertJsonPath('data.entry.id', $id);
        $this->correct(['amount' => '100'], $key)->assertStatus(409);
        // The answer was lost before it was kept: the entry says it
        IdempotencyKey::query()->delete();
        $this->correct(key: $key)->assertCreated()->assertJsonPath('data.entry.id', $id);
        $this->assertSame([1, 1], [AgentEntry::query()->count(), AuditLog::query()->where('action', 'admin.agents.pay_corrected')->count()]);
        // Another correction is another one, whosever key it has
        IdempotencyKey::query()->delete();
        $this->correct(['amount' => '100'], $key)->assertCreated()->assertJsonPath('data.entry.amount', '100.00');
        $this->correct(key: $key, token: $this->confirmedSession($this->makeMember(PlatformRole::FINANCE)))->assertCreated();
        $this->assertSame(3, AgentEntry::query()->count());
    }

    /** They could approve no list with it, and nobody else can. */
    public function test_the_only_superadmin_writes_none(): void
    {
        $this->makeContract($this->ali);
        $boss = $this->makeMember();
        $token = $this->confirmedSession($boss);
        $other = $this->makeMember(attributes: ['platform_disabled_at' => now()]);
        $this->makeMember(twoFactor: false);
        AgentContract::assertAnswers('admin.agent_corrected.403.only_superadmin', $this->correct(token: $token));
        $this->assertSame(0, AgentEntry::query()->count());
        $this->correct()->assertCreated();
        $other->forceFill(['platform_disabled_at' => null])->save();
        $this->correct(token: $token)->assertCreated();
    }

    public function test_a_place_they_hold_or_held_and_a_dispute_of_theirs(): void
    {
        $this->makeContract($this->ali);
        $vali = $this->makeAgent(name: 'Vali Agent');
        $moved = $this->makePlace($this->ali);
        $moved->record(AgentPlaceEventKind::MOVED);
        $moved->update(['agent_id' => $vali->id]);
        $this->correct(['place_uuid' => $moved->uuid])->assertCreated();
        $theirs = $this->makePlace($vali);
        $dispute = fn (Agent $agent) => AgentDispute::query()->create(['uuid' => $this->disputeUuid(), 'agent_id' => $agent->id, 'month' => '2027-01-01', 'kind' => 'orders']);
        foreach ([['place_uuid' => $theirs->uuid], ['place_uuid' => (string) Str::uuid()], ['dispute_uuid' => $dispute($vali)->uuid], ['dispute_uuid' => (string) Str::uuid()]] as $foreign) {
            AgentContract::assertAnswers('admin.agent_corrected.404.not_found', $this->correct($foreign));
        }
        $this->payJson('/agents/999999/pay/corrections', $this->token, ['amount' => '1', 'reason' => 'Sinov'])->assertNotFound()->assertJsonPath('code', 'not_found');

        // It belongs to the month the dispute is about, and is paid now
        $mine = $dispute($this->ali);
        $entry = $this->correct(['dispute_uuid' => $mine->uuid])->assertCreated()->json('data.entry');
        $this->assertSame(['2027-01', '2027-03-01', $mine->id], [$entry['month'], $entry['earned_on'], AgentEntry::query()->find($entry['id'])?->dispute_id]);
    }
}
