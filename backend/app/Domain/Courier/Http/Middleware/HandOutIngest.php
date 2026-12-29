<?php

namespace App\Domain\Courier\Http\Middleware;

use App\Domain\Courier\Shifts\CourierDevice;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Tracking\IngestToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7, K3-S5: `courier.ingest-token`: puts `ingest` into the 200 of POST /courier/shift/start. Listed before the
 * Idempotency-Key check, which keeps the answer of the controller in PostgreSQL for a repeat: the token is not in it (no
 * token of ours is ever in a table), and a repeat gets one of its own, or none if the shift is over by then.
 */
class HandOutIngest
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        $body = $response->getStatusCode() === 200 ? json_decode((string) $response->getContent(), true) : null;
        // `gps` says that the store's couriers are tracked: without it nothing is asked and nothing is rewritten
        if (!$user instanceof User || !is_array($body) || !isset($body['data']['gps'])) {
            return $response;
        }
        $deviceId = CourierDevice::idOf($user);
        $shift = app(CourierShifts::class)->open((int) $user->id, (int) $user->store_id);
        $body['data']['ingest'] = $shift !== null ? IngestToken::forPhone($shift, $deviceId) : null;

        return $response->setContent(json_encode($body, JSON_THROW_ON_ERROR));
    }
}
