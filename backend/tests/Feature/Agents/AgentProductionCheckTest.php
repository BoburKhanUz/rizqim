<?php

namespace Tests\Feature\Agents;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** app:check-production about the field agents: silent while they are off, and nobody is let in half set up. */
class AgentProductionCheckTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $config */
    private function check(array $config): string
    {
        config([
            'services.telegram.bot_token' => 'the-customers-bot', 'services.telegram.webapp_url' => 'https://app.sinov.example/', 'agents.enabled' => true,
            'services.agent_telegram' => ['bot_token' => 'the-agents-bot', 'bot_username' => 'SinovAgentBot', 'webhook_secret' => 'sinov_secret'], ...$config,
        ]);
        Artisan::call('app:check-production');

        return Artisan::output();
    }

    public function test_each_missing_piece_is_named(): void
    {
        $this->assertStringNotContainsString('AGENT', $this->check(['agents.enabled' => false, 'services.agent_telegram' => []]));
        $this->assertStringNotContainsString('AGENT_TELEGRAM', $this->check([]));
        foreach ([
            'AGENT_TELEGRAM_BOT_TOKEN o\'rnatilmagan' => ['services.agent_telegram.bot_token' => ''],
            'bir xil: agentlarga alohida bot kerak' => ['services.agent_telegram.bot_token' => 'the-customers-bot'],
            'AGENT_TELEGRAM_WEBHOOK_SECRET' => ['services.agent_telegram.webhook_secret' => 'bad secret!'],
            'AGENT_TELEGRAM_BOT_USERNAME' => ['services.agent_telegram.bot_username' => '@SinovAgentBot'],
            'TELEGRAM_WEBAPP_URL dan olinadi' => ['services.telegram.webapp_url' => 'http://app.sinov.example'],
        ] as $said => $config) {
            $this->assertStringContainsString($said, $this->check($config));
        }
    }
}
