<?php

namespace App\Domain\Agents;

use App\Domain\Agents\Enums\AgentReason;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A refusal of the agents' app or of its part of the control centre: thrown from anywhere, answered in the envelope with its
 * `data.reason` (and, in the admin API, `code`, as every refusal there). The words and the sentences are AgentReason's.
 */
class AgentRefusal extends RuntimeException implements ShouldntReport
{
    /**
     * @param  array<string, mixed>  $data  what `data` carries besides the reason: never a phone, a name of a person or a limit
     * @param  string|null  $text  the reason's own sentence with what it is about
     */
    public function __construct(public readonly AgentReason $reason, public readonly array $data = [], ?string $text = null)
    {
        parent::__construct($text ?? $reason->text());
    }

    public function render(Request $request): JsonResponse
    {
        $admin = $request->is('api/v1/admin/*') ? ['code' => $this->reason->value] : [];

        return response()->json(['success' => false, 'message' => $this->getMessage(), ...$admin, 'data' => ['reason' => $this->reason->value, ...$this->data]], $this->reason->status());
    }

    public static function notFound(): self
    {
        return new self(AgentReason::NOT_FOUND);
    }
}
