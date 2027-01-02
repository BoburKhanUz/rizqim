<?php

namespace Tests\Feature\Agents;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** Signing in and reading; the office and its agents. The file of whoever writes AgentPeopleController and AdminAgentController. */
class AgentPeopleRoutesTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;

    /** Answered with their example still; a written route leaves this list */
    private const WAITING = [
        'agents.session',
        'agents.me',
        'agents.today',
        'agents.places',
        'agents.place.agreed',
    ];

    private const WAITING_OFFICE = [
        'admin.agents',
        'admin.agents_invited',
        'admin.agents_invited_again',
        'admin.agents_blocked',
        'admin.agents_unblocked',
        'admin.agents_moved',
        'admin.application_given',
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
        $this->assertStub($fixture, $fixture === 'agents.session' ? null : $this->makeAgent());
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
