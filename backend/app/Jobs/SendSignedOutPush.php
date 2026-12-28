<?php

namespace App\Jobs;

use App\Services\Push\FcmClient;
use App\Services\Push\PushContent;
use App\Services\Push\PushStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Phase 7, K1-S2: the last push to a courier's phone that was signed out (`session_revoked`: the app locks itself, its
 * journal stays). The device row no longer holds the token, so the job carries it (encrypted in the queue). One attempt:
 * the phone is refused with 401 at its next call anyway.
 */
class SendSignedOutPush implements ShouldBeEncrypted, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /**
     * @param  list<string>  $tokens
     */
    public function __construct(
        public array $tokens,
        public PushContent $content,
    ) {}

    public function handle(FcmClient $fcm): void
    {
        if ($this->content->expired() || !$fcm->isConfigured()) {
            return;
        }
        foreach ($this->tokens as $token) {
            $outcome = $fcm->send($this->content, $token);
            if (in_array($outcome->status, [PushStatus::RETRY, PushStatus::FAILED], true)) {
                Log::info('The signed-out push did not go out', ['detail' => $outcome->detail]);
            }
        }
    }
}
