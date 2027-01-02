<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Consent\ConsentButton;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\CustomerApp\CustomerAppFlow;
use Tests\Feature\PosBooking\FakeSmsService;

/** An agent, a place, a restaurant owner's phone that gets its SMS whole, and the customers' bot (CustomerAppFlow). */
trait OwnerConsentFixtures
{
    use AgentFixtures;
    use CustomerAppFlow;

    protected const OWNER = '+998935550011';

    protected const CHAT = '7300';

    protected Agent $agent;

    protected AgentPlace $place;

    protected FakeSmsService $texts;

    protected function setUpConsent(): void
    {
        $this->setUpCustomerApp();
        $this->setUpAgents();
        $this->texts = new FakeSmsService();
        $this->app->instance(SmsServiceInterface::class, $this->texts);
        $this->agent = $this->makeAgent();
        $this->place = $this->draft($this->agent);
    }

    protected function draft(Agent $agent, array $with = []): AgentPlace
    {
        return $this->makePlace($agent, ['name' => 'Baraka oshxonasi', 'owner_phone' => self::OWNER, 'owner_name' => 'Karim aka', ...$with]);
    }

    protected function ask(?AgentPlace $place = null, string $channel = 'auto'): TestResponse
    {
        $place ??= $this->place;

        return $this->agentJson($place->agent, 'POST', "places/{$place->uuid}/consent/send", ['channel' => $channel]);
    }

    protected function tell(string $code, ?AgentPlace $place = null): TestResponse
    {
        $place ??= $this->place;

        return $this->agentJson($place->agent, 'POST', "places/{$place->uuid}/consent", ['code' => $code]);
    }

    /** The code of the last SMS */
    protected function texted(): string
    {
        $this->assertSame(1, preg_match('/ayting: (\d{6})\b/', (string) (end($this->texts->sent)['text'] ?? ''), $match));

        return $match[1];
    }

    /** The code of the bot's last message to the chat */
    protected function botCode(string $chat = self::CHAT): string
    {
        $messages = $this->botMessages($chat);
        $this->assertSame(1, preg_match('/ayting: (\d{6})\b/', (string) (end($messages)['text'] ?? ''), $match));

        return $match[1];
    }

    /** Under the message that went to self::OWNER, whatever the place has now */
    protected function pressNotMe(AgentPlace $place, int|string $from, ?string $data = null): TestResponse
    {
        static $update = 100;
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => ++$update, 'callback_query' => [
            'id' => "cb-{$update}", 'from' => ['id' => (int) $from, 'first_name' => 'Karim', 'is_bot' => false],
            'message' => ['message_id' => 1001, 'chat' => ['id' => (int) $from, 'type' => 'private']], 'data' => $data ?? ConsentButton::under($place, self::OWNER)[0][0]['callback_data'],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'customer-app-secret']);
    }

    /** What the last press was answered with */
    protected function answered(): string
    {
        $answers = array_filter($this->bot, fn (array $call) => $call['method'] === 'answerCallbackQuery');

        return (string) (end($answers)['params']['text'] ?? '');
    }
}
