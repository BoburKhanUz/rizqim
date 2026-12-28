<?php

namespace App\Domain\Partner\Alerts\Push;

use App\Domain\Partner\Enums\OrderAlertPushEvent;
use App\Services\Push\FcmClient;
use App\Services\Push\PushContent;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 6.1, 6.3): the FCM message of the order alarm. Unlike every other push of RIZQIM it is
 * data only (the phone's own Kotlin code builds the notification and rings), without a collapse key (two alerts must
 * not replace each other) and short-lived: a ring FCM holds longer than its ttl dies there instead of ringing late.
 *
 * One attempt per call, with short timeouts: the next ring comes in 30 seconds anyway, and one slow answer must not
 * hold up the other phones. (`stop` is tried again by its job.)
 */
class AlertFcmClient extends FcmClient
{
    private const CONNECT_TIMEOUT_S = 3;

    private const TIMEOUT_S = 6;

    /**
     * @return array{message: array<string, mixed>}
     */
    public function payload(PushContent $content, string $token): array
    {
        $data = $content->stringData();
        $event = OrderAlertPushEvent::from($data['event'] ?? '');

        return ['message' => [
            'token' => $token,
            'data' => $data,
            'android' => ['priority' => OrderAlertPushEvent::PRIORITY, 'ttl' => $event->ttl() . 's'],
        ]];
    }

    protected function request(): PendingRequest
    {
        return Http::connectTimeout(self::CONNECT_TIMEOUT_S)->timeout(self::TIMEOUT_S);
    }
}
