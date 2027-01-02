<?php

namespace Tests\Feature\Agents;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The draft and the consent. The file of whoever writes AgentDraftController and AgentConsentController. */
class AgentDraftRoutesTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    /** Answered with their example still; a written route leaves this list */
    private const WAITING = [
        'agents.similar',
        'agents.update',
        'agents.photo',
        'agents.submit',
        'agents.give_up',
        'agents.contacted',
        'agents.pos_wanted',
        'agents.consent_send',
        'agents.consent',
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
}
