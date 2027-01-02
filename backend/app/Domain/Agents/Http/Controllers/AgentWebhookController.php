<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Http\AgentShapes;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
    public function handle(Request $request): JsonResponse
    {
        return $this->success();
    }
}
