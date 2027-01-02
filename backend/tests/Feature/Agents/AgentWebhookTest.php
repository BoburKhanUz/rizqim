<?php

namespace Tests\Feature\Agents;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The agents' bot: its webhook has a secret and one answer of its own; `telegram:set-webhook --bot=agents` and the customers' beside it. */
class AgentWebhookTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        config([
            'app.url' => 'https://api.example.uz',
            'telegram.webhook_url' => null,
            'services.telegram.bot_token' => 'mijozlar-boti',
            'services.telegram.webhook_secret' => 'mijozlar-siri',
            'services.telegram.webapp_url' => 'https://app.example.uz',
            'services.agent_telegram.bot_token' => 'agentlar-boti',
            'services.agent_telegram.webhook_secret' => 'agentlar-siri',
        ]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
    }

    private function write(int $from, string $text = '/start', ?string $secret = 'agentlar-siri', string $chat = 'private'): TestResponse
    {
        $this->flushHeaders();

        return $this->postJson('/api/v1/telegram/agents/webhook', ['update_id' => 1, 'message' => ['from' => ['id' => $from, 'first_name' => 'Maxfiyism'], 'chat' => ['id' => $from, 'type' => $chat], 'text' => $text]], $secret !== null ? ['X-Telegram-Bot-Api-Secret-Token' => $secret] : []);
    }

    public function test_a_stranger_cannot_call_it(): void
    {
        foreach ([null, '', 'boshqa', 'mijozlar-siri'] as $secret) {
            $this->write(1, secret: $secret)->assertForbidden();
        }
        config(['services.agent_telegram.webhook_secret' => null]);
        $this->write(1, secret: '')->assertForbidden();
        // Nor does this secret open the customers' webhook
        $this->postJson('/api/v1/telegram/webhook', ['update_id' => 1], ['X-Telegram-Bot-Api-Secret-Token' => 'agentlar-siri'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_it_gives_an_agent_the_button_and_says_to_others_whom_it_is_for(): void
    {
        $agent = $this->makeAgent();
        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);

        $this->write($agent->telegram_id, 'salom')->assertOk();
        $this->write(77)->assertOk();
        $this->write($blocked->telegram_id)->assertOk();
        $this->write($agent->telegram_id, chat: 'group')->assertOk();
        $this->postJson('/api/v1/telegram/agents/webhook', ['update_id' => 2, 'message' => 'x'], ['X-Telegram-Bot-Api-Secret-Token' => 'agentlar-siri'])->assertOk();

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0])->all();
        $this->assertSame([$agent->telegram_id, 77], array_map(fn (Request $request) => $request['chat_id'], $sent));
        $this->assertStringContainsString('/botagentlar-boti/', $sent[0]->url());
        $this->assertSame('https://app.example.uz/agents/', json_decode($sent[0]['reply_markup'], true)['inline_keyboard'][0][0]['web_app']['url']);
        $this->assertStringContainsString('faqat RIZQIM agentlari uchun', $sent[1]['text']);
        $this->assertArrayNotHasKey('reply_markup', $sent[1]->data());
    }

    public function test_the_log_has_nothing_a_person_typed(): void
    {
        $log = '';
        Log::shouldReceive('info')->andReturnUsing(function (string $line, array $context = []) use (&$log) {
            $log .= $line . json_encode($context);
        });
        $this->write(77, 'maxfiy soz')->assertOk();
        $this->assertStringContainsString('77', $log);
        $this->assertDoesNotMatchRegularExpression('/maxfiy/i', $log);
    }

    public function test_the_command_sets_up_the_agents_bot(): void
    {
        $this->artisan('telegram:set-webhook', ['--bot' => 'agents', '--if-configured' => true])->assertSuccessful();

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0])->all();
        $this->assertSame(['setWebhook', 'setChatMenuButton', 'setMyShortDescription'], array_map(fn (Request $request) => basename($request->url()), $sent));
        $this->assertStringContainsString('/botagentlar-boti/', $sent[0]->url());
        $this->assertSame(['url' => 'https://api.example.uz/api/v1/telegram/agents/webhook', 'secret_token' => 'agentlar-siri', 'allowed_updates' => ['message']], $sent[0]->data());
        $this->assertSame('https://app.example.uz/agents/', $sent[1]['menu_button']['web_app']['url']);

        config(['telegram.webhook_url' => 'https://bot.example.uz/api/v1/telegram/webhook']);
        $this->artisan('telegram:set-webhook', ['--bot' => 'agents'])->assertSuccessful();
        Http::assertSent(fn (Request $request) => ($request->data()['url'] ?? null) === 'https://bot.example.uz/api/v1/telegram/agents/webhook');
    }

    public function test_the_command_refuses_what_cannot_work_and_never_prints_the_token(): void
    {
        $agents = ['--bot' => 'agents'];
        $this->artisan('telegram:set-webhook', ['--bot' => 'boshqa'])->assertFailed();
        config(['services.agent_telegram.webhook_secret' => 'bu yaramaydi']);
        $this->artisan('telegram:set-webhook', $agents)->assertFailed();
        config(['services.agent_telegram.webhook_secret' => 'agentlar-siri', 'services.telegram.webapp_url' => null]);
        $this->artisan('telegram:set-webhook', $agents)->assertFailed();
        config(['services.telegram.webapp_url' => 'https://app.example.uz', 'agents.enabled' => false]);
        $this->artisan('telegram:set-webhook', $agents)->assertFailed();
        $this->artisan('telegram:set-webhook', [...$agents, '--if-configured' => true])->assertSuccessful();
        config(['agents.enabled' => true, 'services.agent_telegram.bot_token' => null]);
        $this->artisan('telegram:set-webhook', $agents)->assertFailed();
        $this->artisan('telegram:set-webhook', [...$agents, '--if-configured' => true])->assertSuccessful();
        Http::assertNothingSent();

        config(['services.agent_telegram.bot_token' => 'agentlar-boti']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn () => throw new ConnectionException('cURL error 6 for https://api.telegram.org/botagentlar-boti/setWebhook'));
        $this->assertSame(1, Artisan::call('telegram:set-webhook', $agents));
        $this->assertStringNotContainsString('agentlar-boti', Artisan::output());
    }

    public function test_the_customers_command_is_as_it_was(): void
    {
        $this->artisan('telegram:set-webhook', ['--if-configured' => true])->assertSuccessful();
        $sent = Http::recorded()->map(fn (array $pair) => [$pair[0]->url(), $pair[0]->data()])->all();
        $this->assertSame([['https://api.telegram.org/botmijozlar-boti/setWebhook', ['url' => 'https://api.example.uz/api/v1/telegram/webhook', 'secret_token' => 'mijozlar-siri', 'allowed_updates' => ['message', 'callback_query']]]], $sent);
    }
}
