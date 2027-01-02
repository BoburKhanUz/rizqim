<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** "Xato haqida yozish" and "E'tirozlar": what an agent says is wrong, and what the office answers. */
class AgentDisputesTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOffice;
    use RefreshDatabase;

    private Agent $ali;

    private AgentPlace $place;

    private User $seller;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayOffice();
        $this->typed(['agents_dispute_days' => '9']);
        config(['services.agent_telegram.bot_token' => 'agentlar-boti']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
        // The 18th in Tashkent, still the 17th in UTC
        $this->travelTo(Carbon::parse('2027-02-18 02:00', 'Asia/Tashkent'));
        $this->ali = $this->makeAgent(name: 'Ali Agent');
        $this->place = $this->makePlace($this->ali, ['name' => 'Namuna kafesi', 'owner_phone' => '+998935550077', 'owner_name' => 'Karim aka']);
        $this->seller = $this->makeMember(PlatformRole::SALES);
        $this->token = $this->signIn($this->seller);
    }

    private function write(array $data = [], ?Agent $agent = null): \Illuminate\Testing\TestResponse
    {
        return $this->agentJson($agent ?? $this->ali, 'POST', 'pay/disputes', $data + ['uuid' => $this->disputeUuid(), 'month' => '2027-02', 'kind' => 'orders']);
    }

    private function answer(string $uuid, string $answer = 'Tekshirdik, tuzatish yozdik.', ?string $token = null): \Illuminate\Testing\TestResponse
    {
        return $this->adminJson('POST', "/agent-disputes/{$uuid}/answer", $token ?? $this->token, ['answer' => $answer]);
    }

    public function test_an_agent_says_what_is_wrong_once(): void
    {
        $uuid = $this->disputeUuid();
        $said = $this->write(['uuid' => $uuid, 'place_uuid' => $this->place->uuid]);
        AgentContract::assertAnswers('agents.pay_dispute', $said);
        $this->assertSame([$uuid, 'orders', 'Namuna kafesi', '2027-02', 'open', '2027-02-27'], [$said->json('data.uuid'), $said->json('data.kind'), $said->json('data.place.name'), $said->json('data.month'), $said->json('data.state'), $said->json('data.due_on')]);
        // The same message sent again, in any letters, is the same one
        $this->assertSame($said->json(), $this->write(['uuid' => strtoupper($uuid), 'place_uuid' => $this->place->uuid])->assertCreated()->json());
        AgentContract::assertAnswers('agents.pay_dispute.409.dispute_open', $this->write(['place_uuid' => $this->place->uuid]));
        // Another month, kind or place is another thing
        $this->write()->assertCreated();
        $this->write(['place_uuid' => $this->place->uuid, 'month' => '2027-01'])->assertCreated();
        $this->write(['place_uuid' => $this->place->uuid, 'kind' => 'opening'])->assertCreated();
        $this->typed(['agents_dispute_days' => '']);
        AgentContract::assertAnswers('agents.pay_dispute.other', $other = $this->write(['kind' => 'other', 'text' => "Haqim o'tgan oydagidan kam."]));
        $this->assertNull($other->json('data.due_on'));
        $this->write(['kind' => 'other'])->assertStatus(422)->assertJsonPath('errors.text.0', "Nima noto'g'riligini yozing.");
        $this->write(['month' => '2027-03'])->assertStatus(422)->assertJsonPath('errors.month.0', 'Bu oy hali boshlanmagan.');
        $this->assertSame(5, AgentDispute::query()->count());

        // Answered: the same may be said anew
        $this->answer($uuid)->assertOk();
        $this->write(['place_uuid' => $this->place->uuid])->assertCreated();
    }

    public function test_a_place_they_never_held_and_another_agents_message_are_not_there(): void
    {
        $vali = $this->makeAgent(name: 'Vali Agent');
        $uuid = $this->disputeUuid();
        $this->write(['uuid' => $uuid], $vali)->assertCreated();
        AgentContract::assertAnswers('agents.pay_dispute.404.not_found', $this->write(['uuid' => $uuid]));
        AgentContract::assertAnswers('agents.pay_dispute.404.not_found', $this->write(['place_uuid' => $this->place->uuid], $vali));
        AgentContract::assertAnswers('agents.pay_dispute.404.not_found', $this->write(['place_uuid' => (string) Str::uuid()]));
        $this->place->record(AgentPlaceEventKind::MOVED);
        $this->place->update(['agent_id' => $vali->id]);
        $this->write(['place_uuid' => $this->place->uuid])->assertCreated();
        $this->assertSame([1, 1], [AgentDispute::query()->where('agent_id', $vali->id)->count(), AgentDispute::query()->where('agent_id', $this->ali->id)->count()]);
    }

    public function test_the_office_answers_once_and_the_agent_is_told(): void
    {
        $uuid = $this->write(['place_uuid' => $this->place->uuid])->json('data.uuid');
        $dispute = AgentDispute::query()->sole();
        $contract = $this->makeContract($this->ali);
        foreach (['2600', '-100'] as $amount) {
            $this->makeEntry($contract, AgentEntryKind::CORRECTION, $amount, '2027-02-18', with: ['dispute_id' => $dispute->id]);
        }
        $answered = $this->answer(strtoupper($uuid));
        AgentContract::assertAnswers('admin.agent_dispute_answered', $answered);
        $this->assertSame(['answered', $this->seller->id, '2500.00', false], [$answered->json('data.state'), $answered->json('data.answered_by.id'), $answered->json('data.corrected'), $answered->json('data.late')]);
        $this->answer($uuid)->assertOk();
        AgentContract::assertAnswers('admin.agent_dispute_answered.409.dispute_answered', $this->answer($uuid, 'Boshqa javob'));
        AgentContract::assertAnswers('admin.agent_dispute_answered.409.dispute_answered', $this->answer($uuid, token: $this->signIn($this->makeMember(PlatformRole::SALES))));
        $this->answer((string) Str::uuid())->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->assertSame(['Tekshirdik, tuzatish yozdik.', 1], [$dispute->refresh()->answer, AuditLog::query()->where('action', 'admin.agents.dispute_answered')->count()]);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => (int) $request['chat_id'] === $this->ali->telegram_id && str_contains($request['text'], "e'tirozingizga javob"));
        // The agent sees the answer, and not who of the office wrote it or what stands beside it
        $seen = $this->write(['uuid' => $uuid])->assertCreated();
        AgentContract::assertAnswers('agents.pay_dispute', $seen);
        $this->assertSame('Tekshirdik, tuzatish yozdik.', $seen->json('data.answer'));
        foreach ([$this->seller->name, 'Karim', '5550077', 'answered_by', 'corrected', 'late', '"id"', 'agent'] as $ofTheOffice) {
            $this->assertStringNotContainsString($ofTheOffice, (string) $seen->getContent());
        }
    }

    public function test_the_open_ones_first_the_oldest_of_them_first(): void
    {
        $at = function (string $day, ?string $answeredOn = null) {
            static $month = 0;

            return AgentDispute::query()->forceCreate(['uuid' => $this->disputeUuid(), 'agent_id' => $this->ali->id, 'month' => Carbon::parse('2025-01-01')->addMonths($month++)->toDateString(), 'kind' => 'orders', 'created_at' => $day,
                ...($answeredOn !== null ? ['answer' => 'Javob', 'answered_by' => $this->seller->id, 'answered_at' => $answeredOn] : [])])->uuid;
        };
        $a = $at('2027-02-01', '2027-02-02');
        $b = $at('2027-02-08');
        $c = $at('2027-02-09', '2027-02-17');
        $d = $at('2027-02-09');
        $all = $this->adminJson('GET', '/agent-disputes', $this->token);
        AgentContract::assertAnswers('admin.agent_disputes', $all);
        // Written on the 8th, to be answered by the 17th: late on the 18th
        $this->assertSame([[$b, true], [$d, false], [$c, false], [$a, false]], array_map(fn (array $one) => [$one['uuid'], $one['late']], $all->json('data.disputes')));
        $this->assertSame(2, $all->json('data.open'));
        $of = fn (string $state) => $this->adminJson('GET', "/agent-disputes?state={$state}", $this->token)->assertOk()->json('data');
        $this->assertSame([[$b, $d], [$c, $a], 2], [array_column($of('open')['disputes'], 'uuid'), array_column($of('answered')['disputes'], 'uuid'), $of('answered')['open']]);

        foreach (range(1, 48) as $i) {
            $at('2027-02-10', $i % 2 ? '2027-02-11' : null);
        }
        $first = $this->adminJson('GET', '/agent-disputes', $this->token)->assertJsonCount(50, 'data.disputes')->json('data');
        $second = $this->adminJson('GET', "/agent-disputes?cursor={$first['next_cursor']}", $this->token)->assertJsonPath('data.next_cursor', null)->json('data');
        $this->assertSame([$c, $a], array_column($second['disputes'], 'uuid'));
        $this->assertSame([26, 26], [$first['open'], count(array_filter($first['disputes'], fn (array $one) => $one['state'] === 'open'))]);
    }
}
