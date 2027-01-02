<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Bot\AgentMessages;
use App\Jobs\SendTelegramRequest;
use App\Services\Telegram\TelegramBotApi;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** The agents' bot writes to agents with its own token; the customers' bot, with the jobs queued before there were two, is as it was. */
class AgentMessagesTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    /** serialize() of a job as the release before the second bot queued it */
    private const OLD_JOB = 'O:28:"App\Jobs\SendTelegramRequest":19:{s:5:"tries";i:5;s:7:"timeout";i:60;s:8:"notAfter";N;s:4:"card";N;s:6:"method";s:11:"sendMessage";s:6:"params";a:2:{s:7:"chat_id";s:4:"5009";s:4:"text";s:5:"Salom";}s:12:"notification";N;s:3:"job";N;s:10:"connection";N;s:5:"queue";N;s:12:"messageGroup";N;s:12:"deduplicator";N;s:5:"delay";N;s:11:"afterCommit";N;s:10:"middleware";a:0:{}s:7:"chained";a:0:{}s:15:"chainConnection";N;s:10:"chainQueue";N;s:19:"chainCatchCallbacks";N;}';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        config([
            'services.telegram.bot_token' => 'mijozlar-boti',
            'services.telegram.webapp_url' => 'https://app.example.uz/',
            'services.agent_telegram.bot_token' => 'agentlar-boti',
        ]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
    }

    /** @return list<array{bot: string, chat: string, text: string}> */
    private function sent(): array
    {
        return Http::recorded()->map(fn (array $pair) => [
            'bot' => explode('/', (string) parse_url($pair[0]->url(), PHP_URL_PATH))[1], 'chat' => (string) $pair[0]['chat_id'], 'text' => (string) $pair[0]['text'],
        ])->all();
    }

    public function test_each_event_is_one_message_of_the_agents_bot(): void
    {
        $agent = $this->makeAgent();
        $place = $this->makePlace($agent, ['name' => 'Osiyo_oshxonasi*', 'owner_phone' => '+998935550077', 'owner_name' => 'Karim aka', 'return_reason' => 'Rasm xira']);
        $messages = app(AgentMessages::class);

        $messages->joined($agent);
        $messages->applicationGiven($place);
        $messages->approved($place);
        $messages->returned($place);
        $messages->reservationEndsTomorrow($place);
        $messages->rejected($place);

        $sent = $this->sent();
        $this->assertCount(6, $sent);
        foreach ($sent as $i => $message) {
            $this->assertSame(['botagentlar-boti', (string) $agent->telegram_id], [$message['bot'], $message['chat']]);
            $this->assertStringNotContainsString('5550077', $message['text']);
            $this->assertStringNotContainsString('Karim', $message['text']);
            if ($i > 0) {
                $this->assertStringContainsString('«Osiyo_oshxonasi*»', $message['text']);
            }
        }
        $this->assertStringContainsString('Rasm xira', $sent[3]['text']);
        Http::assertSent(fn (Request $request) => json_decode($request['reply_markup'], true)['inline_keyboard'][0][0] === ['text' => 'Ilovani ochish', 'web_app' => ['url' => 'https://app.example.uz/agents/']]);
    }

    public function test_moved_places_are_one_message_to_each_of_the_two(): void
    {
        [$from, $to] = [$this->makeAgent(), $this->makeAgent(name: 'Dilnoza Agent')];

        app(AgentMessages::class)->moved($from, $to, ['Birinchi', 'Ikkinchi', 'Uchinchi']);

        $sent = $this->sent();
        $this->assertSame([(string) $from->telegram_id, (string) $to->telegram_id], array_column($sent, 'chat'));
        foreach ($sent as $message) {
            $this->assertStringContainsString('3 ta joy', $message['text']);
            $this->assertDoesNotMatchRegularExpression('/Dilnoza|Sardor/', $message['text']);
        }
        app(AgentMessages::class)->moved($from, $to, []);
        $this->assertCount(2, $this->sent());
    }

    public function test_it_waits_for_the_transaction_and_goes_with_its_rollback(): void
    {
        $agent = $this->makeAgent();
        try {
            DB::transaction(function () use ($agent) {
                app(AgentMessages::class)->joined($agent);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        Http::assertNothingSent();

        DB::transaction(function () use ($agent) {
            app(AgentMessages::class)->joined($agent);
            Http::assertNothingSent();
        });
        Http::assertSentCount(1);
    }

    public function test_it_is_silent_when_there_is_nobody_to_write_to(): void
    {
        $messages = app(AgentMessages::class);
        $messages->joined($this->makeAgent(['joined_at' => null, 'telegram_id' => null, 'consent_at' => null, 'consent_version' => null]));
        $messages->joined($this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']));
        $agent = $this->makeAgent();
        config(['services.agent_telegram.bot_token' => null]);
        $messages->joined($agent);
        config(['services.agent_telegram.bot_token' => 'agentlar-boti', 'agents.enabled' => false]);
        $messages->joined($agent);

        Http::assertNothingSent();
    }

    public function test_the_customers_bot_is_as_it_was_and_so_are_the_jobs_queued_before(): void
    {
        $agents = app(TelegramMessenger::class)->forBot(TelegramBotApi::AGENTS);
        $agents->sendMessage(1, 'agentga');
        app(TelegramMessenger::class)->sendMessage(2, 'mijozga');
        $agents->sendMessagesInOrder(1, [['bir'], ['ikki']]);
        $agents->sendMessageLater(0, 1, 'keyin');
        $old = unserialize(self::OLD_JOB);
        $this->assertInstanceOf(SendTelegramRequest::class, $old);
        $old->withFakeQueueInteractions()->handle(app(TelegramBotApi::class));
        // As a worker reads it back
        $job = new SendTelegramRequest('sendMessage', ['chat_id' => 3, 'text' => 'navbatdan']);
        $job->bot = TelegramBotApi::AGENTS;
        unserialize(serialize($job))->withFakeQueueInteractions()->handle(app(TelegramBotApi::class));

        $this->assertSame([
            ['botagentlar-boti', 'agentga'], ['botmijozlar-boti', 'mijozga'], ['botagentlar-boti', 'bir'], ['botagentlar-boti', 'ikki'], ['botagentlar-boti', 'keyin'],
            ['botmijozlar-boti', 'Salom'], ['botagentlar-boti', 'navbatdan'],
        ], array_map(fn (array $message) => [$message['bot'], $message['text']], $this->sent()));
    }

    public function test_the_agents_token_is_never_in_the_log(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn () => throw new ConnectionException('cURL error 6 for https://api.telegram.org/botagentlar-boti/sendMessage'));
        $lines = [];
        Log::shouldReceive('warning')->andReturnUsing(function (string $line, array $context = []) use (&$lines) {
            $lines[] = $line . json_encode($context);
        });

        app(AgentMessages::class)->joined($this->makeAgent());
        $job = new SendTelegramRequest('sendMessage', ['chat_id' => 3]);
        $job->bot = TelegramBotApi::AGENTS;
        $job->failed(new \RuntimeException('https://api.telegram.org/botagentlar-boti/sendMessage'));

        $this->assertCount(2, $lines);
        $this->assertStringNotContainsString('agentlar-boti', implode('', $lines));
    }
}
