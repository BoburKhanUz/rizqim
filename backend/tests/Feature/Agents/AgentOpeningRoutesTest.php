<?php

namespace Tests\Feature\Agents;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** The opening, and the office that checks. The file of whoever writes AgentOpeningController and AdminAgentPlaceController. */
class AgentOpeningRoutesTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;

    /** Answered with their example still; a written route leaves this list */
    private const WAITING = [
        'agents.checks',
        'agents.test_order',
        'agents.open',
    ];

    private const WAITING_OFFICE = [
        'admin.agent_places.check',
        'admin.agent_places.unassigned',
        'admin.agent_place',
        'admin.agent_place_approved',
        'admin.agent_place_returned',
    ];

    /** @return array<string, array{string}> */
    public static function waiting(): array
    {
        return array_map(fn (string $name) => [$name], array_combine(self::WAITING, self::WAITING));
    }

    #[DataProvider('waiting')]
    public function test_it_answers_its_example(string $fixture): void
    {
        $this->setUpAgents();
        $this->assertStub($fixture, $this->makeAgent());
    }

    public function test_the_office_is_answered_the_examples(): void
    {
        $this->setUpAgents();
        $token = $this->confirmedSession($this->makeMember());
        foreach (self::WAITING_OFFICE as $fixture) {
            $this->assertStub($fixture, officeToken: $token);
        }
    }
}
