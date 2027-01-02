<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentState;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Http\Controllers\Controller;
use App\Services\Telegram\TelegramBotApi;
use App\Services\Telegram\TelegramMessenger;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** The agents' bot: it has one answer, the button that opens the app (or that this bot is for agents only). */
#[Group('Webhooks')]
class AgentWebhookController extends Controller
{
    use ApiResponse;

    /**
     * The agents' bot
     *
     * Called by Telegram alone, with the agents' own secret in X-Telegram-Bot-Api-Secret-Token.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<string>}')]
    #[ApiDocResponse(404, 'not_found: switched off', type: AgentShapes::ERROR)]
    public function handle(Request $request, TelegramMessenger $telegram): JsonResponse
    {
        $update = $request->all();
        $message = data_get($update, 'message');
        $from = data_get($message, 'from.id');
        // Which update came and from whom, never what a person typed
        Log::info("Agents' bot: update received", ['update_id' => is_int($id = data_get($update, 'update_id')) ? $id : null, 'from_id' => is_int($from) ? $from : null]);

        if (is_int($from) && data_get($message, 'chat.type') === 'private') {
            $state = Agents::rows(fn () => Agent::query()->where('telegram_id', $from)->first())?->state();
            $bot = $telegram->forBot(TelegramBotApi::AGENTS);
            match ($state) {
                AgentState::ACTIVE => $bot->sendMessage($from, 'RIZQIM agentlari ilovasini ochish uchun pastdagi tugmani bosing.', AgentMessages::appButton()),
                AgentState::BLOCKED => null,
                default => $bot->sendMessage($from, "Bu bot faqat RIZQIM agentlari uchun. Agent bo'lsangiz, ofis yuborgan taklif havolasini oching."),
            };
        }

        return $this->success();
    }
}
