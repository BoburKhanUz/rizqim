<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\People\AgentInvitation;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/** Launches of the agents' Mini App, signed as Telegram signs them. */
trait AgentLaunches
{
    protected function setUpBots(): void
    {
        config([
            'services.telegram.bot_token' => 'mijozlar-boti', 'services.telegram.superadmin_chat_id' => '900', 'services.telegram.webapp_url' => 'https://app.example.uz',
            'services.agent_telegram.bot_token' => 'agentlar-boti', 'services.agent_telegram.bot_username' => 'NamunaAgentBot', 'agents.consent_version' => 'test',
        ]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
    }

    /** @param  array<string, mixed>  $user */
    protected function launch(int $telegramId, ?string $startParam = null, string $bot = 'agentlar-boti', array $user = [], ?int $at = null): string
    {
        $fields = ['auth_date' => (string) ($at ?? time()), 'query_id' => 'sinov', 'user' => json_encode(['id' => $telegramId, 'first_name' => 'Sinov', ...$user])];
        if ($startParam !== null) {
            $fields['start_param'] = $startParam;
        }
        ksort($fields);
        $check = implode("\n", array_map(fn (string $key) => "{$key}={$fields[$key]}", array_keys($fields)));

        return http_build_query([...$fields, 'hash' => hash_hmac('sha256', $check, hash_hmac('sha256', $bot, 'WebAppData', true))]);
    }

    protected function enter(string $initData, ?string $accept = null): TestResponse
    {
        return $this->agentJson(null, 'POST', 'session', ['init_data' => $initData] + ($accept !== null ? ['accept' => $accept] : []));
    }

    /** An invited agent and the start parameter of their link. @return array{\App\Domain\Agents\Models\Agent, string} */
    protected function invitedAgent(array $with = []): array
    {
        $invitation = AgentInvitation::make();
        $agent = $this->makeAgent(['telegram_id' => null, 'joined_at' => null, 'consent_at' => null, 'consent_version' => null, ...$invitation->columns(), ...$with]);

        return [$agent, substr($invitation->link(), strpos($invitation->link(), 'i_'))];
    }
}
