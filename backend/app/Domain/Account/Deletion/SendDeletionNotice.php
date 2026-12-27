<?php

namespace App\Domain\Account\Deletion;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Phase 9, C0-S3 (second review): a Telegram notice of an account deletion that the nightly job made and that waits
 * for the morning (DeletionNotices::later). It carries no text and no chat: when it runs it reads the request again
 * (DeletionNotices::deliver) and sends only if the request is still pending and still due on the moment the notice
 * was made for — a request taken back at 03:00 gets no "your account will be deleted" at 09:00.
 */
class SendDeletionNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const REQUESTED = 'requested';

    public const REMINDER = 'reminder';

    public const RESCHEDULED = 'rescheduled';

    public int $tries = 3;

    /** Seconds between tries */
    public int $backoff = 300;

    public function __construct(
        public readonly int $requestId,
        public readonly string $kind,
        public readonly string $executeAfterIso,
    ) {}

    public function handle(DeletionNotices $notices): void
    {
        $notices->deliver($this->requestId, $this->kind, $this->executeAfterIso);
    }
}
