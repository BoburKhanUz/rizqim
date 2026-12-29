<?php

namespace App\Domain\Courier\Http\Middleware;

use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Domain\Courier\Tracking\IngestClaims;
use App\Domain\Courier\Tracking\IngestToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md 5.1): `courier.ingest`, the only guard of POST /courier/locations. The ingest token must be ours and
 * in date, and its shift's permission key must be there and name the same courier, store and device: 401
 * `ingest_invalid` for all of it, with no word about which (the phone stops tracking either way). Tracking switched off
 * on the server is the same 401: phones still running then stop by themselves.
 *
 * It opens no PostgreSQL connection and writes nothing: one read of the shared Redis. That Redis not answering is a 503
 * `geo_unavailable`, never a 401: a phone must not stop for good because of an outage of ours.
 */
class EnsureIngest
{
    public function __construct(private readonly ShiftKey $keys) {}

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $claims = IngestToken::read((string) $request->bearerToken()) ?? throw CourierRefusal::ingestInvalid();
        try {
            $key = $this->keys->get($claims->shiftId);
        } catch (Throwable $e) {
            // Its name alone: a trace and a request are no place for a token
            Log::error('The keys of the couriers\' shifts cannot be read', ['exception' => $e::class]);

            throw CourierRefusal::geoUnavailable();
        }
        if ($key === null || $key['courier_id'] !== $claims->courierId || $key['store_id'] !== $claims->storeId || $key['device_id'] !== $claims->deviceId) {
            throw CourierRefusal::ingestInvalid();
        }
        $request->attributes->set(IngestClaims::class, $claims);

        return $next($request);
    }
}
