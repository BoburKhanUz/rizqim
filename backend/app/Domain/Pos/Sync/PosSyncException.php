<?php

namespace App\Domain\Pos\Sync;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * An offline operation that cannot be applied: a stable `reason` for the till and an Uzbek message for the manager.
 */
final class PosSyncException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    /**
     * Uncaught in an API request: the standard error shape, {success: false, message, data: {reason, ...context}}.
     */
    public function render(Request $request): ?JsonResponse
    {
        if (!$request->is('api/*') && !$request->expectsJson()) {
            return null;
        }

        return response()->json(['success' => false, 'message' => $this->getMessage(), 'data' => ['reason' => $this->reason] + $this->context], 409);
    }
}
