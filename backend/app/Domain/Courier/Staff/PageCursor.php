<?php

namespace App\Domain\Courier\Staff;

use App\Services\Order\OrderQueryService;
use Illuminate\Validation\ValidationException;

/**
 * Phase 7, K1-S2: the `cursor` of the /dispatch lists, in the format of the order lists (checked by them): the time and
 * the id of the last row of a page.
 */
final class PageCursor
{
    private function __construct(
        public readonly string $at,
        public readonly int $id,
    ) {}

    /** The row the next page starts after; null without a cursor. A string that is none is a 422. */
    public static function read(?string $cursor): ?self
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }
        $decoded = app(OrderQueryService::class)->decodeCursor($cursor)
            ?? throw ValidationException::withMessages(['cursor' => "Sahifa belgisi noto'g'ri."]);

        return new self($decoded['created_at'], $decoded['id']);
    }

    /** @param  mixed  $at  the raw column (microseconds kept) */
    public static function write(mixed $at, int $id): string
    {
        return rtrim(strtr(base64_encode((string) json_encode(['t' => (string) $at, 'i' => $id])), '+/', '-_'), '=');
    }
}
