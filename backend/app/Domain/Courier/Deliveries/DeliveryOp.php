<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Enums\ConfirmResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Phase 7, K1-S1: the action of the courier app (an op of POST /courier/sync) behind a move. The sync handler hands it
 * to OrderStatusService::transition as the option OPTION, and the tracker reads it from DeliveryMove::$options: when it
 * happened, where, and how the hand-over was confirmed. No request field maps to the option.
 */
final class DeliveryOp
{
    public const OPTION = 'delivery_op';

    /**
     * @param  Carbon  $occurredAt  when the courier pressed, on the server's clock (shifted and clamped)
     * @param  array<string, mixed>  $payload  the op's validated payload
     * @param  bool  $filled  the step is one the op skipped (a `delivered` that came before any `picked_up`)
     * @param  Carbon|null  $pressedAt  $occurredAt before it was clamped to the assignment of now: it may be older than that
     */
    public function __construct(
        public readonly string $opId,
        public readonly Carbon $occurredAt,
        public readonly Carbon $receivedAt,
        public readonly bool $offline,
        public readonly array $payload = [],
        public readonly ?ConfirmResult $confirmResult = null,
        public readonly bool $filled = false,
        public readonly ?Carbon $pressedAt = null,
    ) {}

    /** When it was really said: what a late word is about is told by it (DeliveryFoods). */
    public function saidAt(): Carbon
    {
        return $this->pressedAt ?? $this->occurredAt;
    }

    public function confirmed(ConfirmResult $result): self
    {
        return new self($this->opId, $this->occurredAt, $this->receivedAt, $this->offline, $this->payload, $result, $this->filled, $this->pressedAt);
    }

    /** The same op of a delivery that was theirs since $assignedAt: it happened no earlier (DeliveryWriter::clamp). */
    public function since(Carbon $assignedAt): self
    {
        return new self($this->opId, DeliveryWriter::clamp($this->saidAt(), $assignedAt, $this->receivedAt), $this->receivedAt, $this->offline, $this->payload, $this->confirmResult, $this->filled, $this->pressedAt);
    }

    /** A step nobody told us of, in a move that has no op of its own: it happened, and is never refused. */
    public static function unseen(): self
    {
        return new self((string) Str::uuid7(), now(), now(), false, [], null, true);
    }

    /** The same moment for a step this op skipped. */
    public function filled(): self
    {
        return new self($this->opId, $this->occurredAt, $this->receivedAt, $this->offline, [], null, true, $this->pressedAt);
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    public function point(): ?array
    {
        $lat = $this->payload['lat'] ?? null;
        $lng = $this->payload['lng'] ?? null;

        return is_numeric($lat) && is_numeric($lng) ? ['lat' => (float) $lat, 'lng' => (float) $lng] : null;
    }

    /**
     * @param  array<string, mixed>  $options  DeliveryMove::$options
     */
    public static function in(array $options): ?self
    {
        $op = $options[self::OPTION] ?? null;

        return $op instanceof self ? $op : null;
    }
}
