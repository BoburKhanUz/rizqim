<?php

namespace Tests\Feature\Agents;

use App\Enums\PlatformRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** Who of the control centre reads Agentlar, who changes it, and what asks for the code of the step-up first. */
class AgentOfficeAccessTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;

    private const READS = ['admin.agents', 'admin.agents.disputes', 'admin.agents.place', 'admin.agents.place_photo', 'admin.agents.places'];

    /** The lists of their pay: a salesperson who works with them sees none */
    private const PAY_READS = ['admin.agents.payouts', 'admin.agents.payouts.list'];

    /** No step-up: nothing of a person, a store, many places or money changes */
    private const LIGHT = ['admin.agents.application_given', 'admin.agents.dispute_answered', 'admin.agents.place_returned'];

    private const STEP_UP = [
        'admin.agents.blocked', 'admin.agents.contract_added', 'admin.agents.contract_changed', 'admin.agents.invited', 'admin.agents.invited_again', 'admin.agents.place_approved', 'admin.agents.places_moved', 'admin.agents.unblocked',
    ];

    private const PAY_STEP_UP = ['admin.agents.pay_corrected', 'admin.agents.payouts.approved', 'admin.agents.payouts.created', 'admin.agents.payouts.paid', 'admin.agents.payouts.rejected'];

    /** @return array<string, string|null> the reason a route refuses this session with; null: it let the request in */
    private function refusals(string $token): array
    {
        $refused = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!in_array('agents.admin', $route->gatherMiddleware(), true)) {
                continue;
            }
            $uri = str_replace(['{uuid}', '{id}', '{contract}', '{kind}'], [(string) Str::uuid(), '1', '1', 'stand'], $route->uri());
            $answer = $this->adminJson($route->methods()[0], Str::after($uri, 'api/v1/admin'), $token);
            $refused[(string) $route->getName()] = $answer->getStatusCode() === 403 ? $answer->json('data.reason') : null;
        }
        ksort($refused);

        return $refused;
    }

    /**
     * @param list<string> $names
     * @return array<string, string|null>
     */
    private function all(array $names, ?string $reason): array
    {
        return array_fill_keys($names, $reason);
    }

    public function test_reading_changing_and_the_step_up_are_asked_for(): void
    {
        $this->setUpAgents();
        $expected = fn (?string $reads, ?string $light, ?string $stepUp, ?string $payReads, ?string $payStepUp, ?string $export) => collect([
            ...$this->all(self::READS, $reads), ...$this->all(self::LIGHT, $light), ...$this->all(self::STEP_UP, $stepUp),
            ...$this->all(self::PAY_READS, $payReads), ...$this->all(self::PAY_STEP_UP, $payStepUp), 'admin.exports.agent_pay' => $export,
            // One agent's own month is for both sides
            'admin.agents.month' => null,
        ])->sortKeys()->all();
        $no = 'forbidden';

        $this->assertSame($expected($no, $no, $no, null, null, null), $this->refusals($this->confirmedSession($this->makeMember(PlatformRole::FINANCE))));
        $this->assertSame($expected($no, $no, $no, null, 'reauth_required', null), $this->refusals($this->signIn($this->makeMember(PlatformRole::FINANCE))));
        $this->assertSame($expected(null, $no, $no, null, $no, $no), $this->refusals($this->confirmedSession($this->makeMember(PlatformRole::VIEWER))));
        $this->assertSame($expected(null, null, 'reauth_required', $no, $no, $no), $this->refusals($this->signIn($this->makeMember(PlatformRole::SALES))));
        $this->assertSame($expected(null, null, null, $no, $no, $no), $this->refusals($this->confirmedSession($this->makeMember(PlatformRole::SALES))));
        // Of neither: nothing at all
        $this->assertSame([$no], array_values(array_unique($this->refusals($this->confirmedSession($this->makeMember(PlatformRole::SUPPORT))))));
    }

    /** Two corrections of the same sum may both be meant: only the key tells a repeat. */
    public function test_money_is_moved_with_a_key_alone(): void
    {
        $this->setUpAgents();
        $root = $this->confirmedSession($this->makeMember());
        foreach (self::PAY_STEP_UP as $name) {
            $this->adminJson('POST', Str::after(str_replace('{id}', '1', (string) Route::getRoutes()->getByName($name)?->uri()), 'api/v1/admin'), $root)->assertStatus(400)->assertJsonPath('data.reason', 'idempotency_key_required');
        }
    }

    /** What is wrong in a body is said by the field, in words, before anything is looked up. */
    public function test_a_wrong_body_is_named_by_its_field(): void
    {
        $this->setUpAgents();
        $root = $this->confirmedSession($this->makeMember());
        $errors = function (string $method, string $uri, array $body) use ($root) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($root)->json($method, '/api/v1/admin' . $uri, $body, ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422)->json('errors');
        };
        $contract = ['kind' => 'gpx', 'number' => 'S-1', 'starts_on' => '2027-01-11', 'ends_on' => '2027-01-10'];
        $this->assertSame(['ends_on' => ["Shartnoma tugaydigan kun boshlangan kundan oldin bo'lmaydi."]], $errors('POST', '/agents/1/contracts', $contract));
        $this->assertSame(['kind' => ['Shartnoma turini tanlang.'], 'number' => ['Shartnoma raqamini yozing, 40 belgigacha.'], 'starts_on' => ['Shartnoma boshlangan kunni tanlang.']], $errors('PUT', '/agents/1/contracts/1', ['kind' => 'boshqa']));
        foreach (['0', '-0', '12.50', '1e5', '', '9999999999'] as $amount) {
            $this->assertSame(["Summani tiyinsiz yozing. Ayirish uchun oldiga minus qo'ying."], $errors('POST', '/agents/1/pay/corrections', ['amount' => $amount, 'reason' => 'Sinov'])['amount'], $amount);
        }
        $paid = $errors('POST', '/agent-pay/lists/1/paid', ['payout_id' => 1, 'way' => 'naqd', 'ref' => implode(' ', array_fill(0, 4, '1234'))]);
        $this->assertSame(['way' => ["To'lov yo'lini tanlang."], 'ref' => ["Karta raqamini emas, to'lov raqamini yozing."]], $paid);
        foreach (['8600.1234.1234.1234', '8600/1234/1234/1234', 'karta 8600-1234 1234_1234'] as $card) {
            $this->assertSame(["Karta raqamini emas, to'lov raqamini yozing."], $errors('POST', '/agent-pay/lists/1/paid', ['payout_id' => 1, 'way' => 'card', 'ref' => $card])['ref'], $card);
        }
        $this->assertSame(['answer' => ['Javobni yozing, 1000 belgigacha.']], $errors('POST', '/agent-disputes/' . Str::uuid() . '/answer', []));
        $this->assertSame(['month'], array_keys($errors('GET', '/agents/1/pay?month=2027-13', [])));
        $this->assertSame(['list_id', 'month'], array_keys($errors('GET', '/exports/agent-pay', [])));
    }
}
