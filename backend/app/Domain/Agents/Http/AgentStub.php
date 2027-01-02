<?php

namespace App\Domain\Agents\Http;

use Illuminate\Http\JsonResponse;

/**
 * For the time the agents' app is being built: a route whose work is not written yet answers its fixture
 * (packages/api-spec/fixtures/agents). Whoever writes the work takes the call away; with the last one this class goes.
 */
final class AgentStub
{
    public static function answer(string $fixture): JsonResponse
    {
        $path = base_path("../packages/api-spec/fixtures/agents/{$fixture}.json");
        if (!is_file($path)) {
            return response()->json(['success' => false, 'message' => 'Bu amal hali tayyor emas.', 'data' => ['reason' => 'not_ready']], 501);
        }
        $fixture = json_decode((string) file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);

        return response()->json($fixture->response, (int) $fixture->status);
    }
}
