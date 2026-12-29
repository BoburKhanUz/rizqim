<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\CourierLocationsRequest;
use App\Domain\Courier\Tracking\GeoDown;
use App\Domain\Courier\Tracking\IngestClaims;
use App\Domain\Courier\Tracking\LocationIntake;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 7, wave K3 (docs/PHASE7_PLAN.md 7.2, 7.5): where the couriers are. Contract: K3-S0 (fixtures `courier.locations*`);
 * behaviour: K3-S5.
 */
#[Group('Courier app', 'Kuryer ilovasi: smena, yetkazishlar, sinxronlash (Phase 7).')]
class CourierLocationController extends Controller
{
    use ApiResponse;

    /**
     * Joylashuv: the phone's points and its signal
     *
     * Not the session: `Authorization: Bearer <ingest.token>` of GET /courier/me or POST /courier/shift/start, good for
     * this route alone and for as long as the shift is open on that phone. The body may be packed (`Content-Encoding:
     * gzip`), at most 16 KB either way. No Idempotency-Key: a batch sent twice does no harm.
     *
     * Only the newest good point is kept, for three minutes; there is no history. Left out without a word (they are not in `accepted`): a
     * point older than `gps.max_age_s`, rougher than 100 m, one that would need more than 150 km/h, a mock one. Every batch, an
     * empty one too, is the phone's signal. The answer sets the pace: `upload_s` and `sample_s` from now on (longer when
     * the server is busy); a `rev` other than the last one: read the deliveries again (null: nothing known); `shift: ended`: stop, as after a 401.
     *
     * 401 `ingest_invalid`: the shift ended, moved to another phone, or tracking was switched off: stop and forget the
     * token; GET /courier/me says what now. 413 and 422: drop the batch. 429 and 503 (nginx's own too: `error` instead of `data.reason`): keep
     * the points and send them with the next batch at the usual pace.
     *
     * @unauthenticated
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::LOCATIONS . '}')]
    #[ApiDocResponse(401, 'ingest_invalid', type: CourierShapes::ERROR)]
    #[ApiDocResponse(413, 'payload_too_large', type: CourierShapes::ERROR)]
    #[ApiDocResponse(503, 'geo_unavailable', type: CourierShapes::ERROR)]
    public function store(CourierLocationsRequest $request): JsonResponse
    {
        /** @var IngestClaims $claims the guard put them there (EnsureIngest) */
        $claims = $request->attributes->get(IngestClaims::class);
        /** @var array{points: array<int, array<string, mixed>>, still?: mixed, sent_at: string} $batch */
        $batch = $request->validated();
        try {
            return $this->success(app(LocationIntake::class)->take($claims, $batch), 'OK');
        } catch (GeoDown) {
            throw CourierRefusal::geoUnavailable();
        }
    }
}
