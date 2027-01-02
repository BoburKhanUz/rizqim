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

    private const READS = ['admin.agents', 'admin.agents.place', 'admin.agents.place_photo', 'admin.agents.places'];

    /** No step-up: nothing of a person, a store or many places changes */
    private const LIGHT = ['admin.agents.application_given', 'admin.agents.place_returned'];

    private const STEP_UP = ['admin.agents.blocked', 'admin.agents.invited', 'admin.agents.invited_again', 'admin.agents.place_approved', 'admin.agents.places_moved', 'admin.agents.unblocked'];

    /** @return array<string, string|null> the reason a route refuses this session with; null: it let the request in */
    private function refusals(string $token): array
    {
        $refused = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!in_array('agents.admin', $route->gatherMiddleware(), true)) {
                continue;
            }
            $uri = str_replace(['{uuid}', '{id}', '{kind}'], [(string) Str::uuid(), '1', 'stand'], $route->uri());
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
        $expected = fn (?string $reads, ?string $light, ?string $stepUp) => collect([...$this->all(self::READS, $reads), ...$this->all(self::LIGHT, $light), ...$this->all(self::STEP_UP, $stepUp)])->sortKeys()->all();

        $this->assertSame($expected('forbidden', 'forbidden', 'forbidden'), $this->refusals($this->confirmedSession($this->makeMember(PlatformRole::FINANCE))));
        $this->assertSame($expected(null, 'forbidden', 'forbidden'), $this->refusals($this->confirmedSession($this->makeMember(PlatformRole::VIEWER))));
        $this->assertSame($expected(null, null, 'reauth_required'), $this->refusals($this->signIn($this->makeMember(PlatformRole::SALES))));
        $this->assertSame($expected(null, null, null), $this->refusals($this->confirmedSession($this->makeMember(PlatformRole::SALES))));
    }
}
