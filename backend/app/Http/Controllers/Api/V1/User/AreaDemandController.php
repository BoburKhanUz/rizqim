<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Domain\AreaDemand\AreaDemand;
use App\Domain\AreaDemand\PlaceNames;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AreaDemandRequest;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Wave X7: "Do'kon ochilsa xabar bering" — the customer's own request to be told when a store starts delivering to a
 * pin nobody delivers to (App\Domain\AreaDemand). Only the pin rounded to about 100 m is stored.
 */
#[Group('Stores', "Restoranlar ro'yxati va baholash.")]
class AreaDemandController extends Controller
{
    private const STATE = 'array{available: bool, requested: bool, lat: string, lng: string, created_at: string|null}';

    /**
     * My request for a point
     *
     * Whether the customer has asked to be told when a store opens at this point (`requested`), and whether new
     * requests are taken at all (`available`: false hides the button). `lat` and `lng` are the point as it is stored:
     * rounded to 0.001 degree (about 100 m).
     */
    #[QueryParameter('lat', description: 'Latitude of the pin.', type: 'float', required: true)]
    #[QueryParameter('lng', description: 'Longitude of the pin.', type: 'float', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::STATE . '}')]
    public function show(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $point = $this->point($request);

        return $this->state($point, app(AreaDemand::class)->open($user, $point['lat'], $point['lng']));
    }

    /**
     * Tell me when a store opens here
     *
     * Stores one open request per customer and point (the pin rounded to about 100 m; the exact pin is not kept).
     * `region` and `district` are a hint: each is kept only when it names a row of `GET /locations` (any spelling the
     * geocoder uses; switched on or not), as that row's name; any other text is dropped. Idempotent: asking again answers the same request
     * (200; the first time 201). When a store's delivery area starts covering the point, the customer gets one
     * Telegram message and the request is closed. 409 `area_covered` when a store already delivers there, 503
     * `area_demand_disabled` when requests are switched off.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::STATE . '}')]
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . self::STATE . '}')]
    #[ApiDocResponse(409, type: 'array{success: false, message: string, code: string}')]
    #[ApiDocResponse(503, type: 'array{success: false, message: string, code: string}')]
    public function store(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'region' => ['nullable', 'string', 'max:200'],
            'district' => ['nullable', 'string', 'max:200'],
        ]);
        $point = ['lat' => (float) $data['lat'], 'lng' => (float) $data['lng']];
        $demand = app(AreaDemand::class);

        $existing = $demand->open($user, $point['lat'], $point['lng']);
        if ($existing !== null) {
            return $this->state($point, $existing);
        }
        if (!AreaDemand::enabled()) {
            return $this->refuse("Bu xizmat hozircha ishlamayapti.", 'area_demand_disabled', 503);
        }
        if ($demand->covered($point['lat'], $point['lng'])) {
            return $this->refuse("Bu manzilga yetkazib beradigan restoran bor. Ro'yxatni yangilang.", 'area_covered', 409);
        }

        // Only rows of the regions / districts reference data are kept, by their own names: never the text as sent
        $place = PlaceNames::canonical($data['region'] ?? null, $data['district'] ?? null);
        $result = $demand->request($user, $point['lat'], $point['lng'], $place['region'], $place['district']);

        return $this->state($point, $result['request'], $result['created'] ? 201 : 200);
    }

    /**
     * Take my request back
     *
     * Cancels the customer's open request for the point. Nothing to cancel answers the same.
     */
    #[QueryParameter('lat', description: 'Latitude of the pin.', type: 'float', required: true)]
    #[QueryParameter('lng', description: 'Longitude of the pin.', type: 'float', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::STATE . '}')]
    public function destroy(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $point = $this->point($request);
        app(AreaDemand::class)->cancel($user, $point['lat'], $point['lng']);

        return $this->state($point, null);
    }

    /**
     * The signed-in customer (staff accounts order nothing for themselves here).
     */
    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === UserRole::CUSTOMER, 403, 'Faqat mijozlar uchun.');

        return $user;
    }

    /**
     * @return array{lat: float, lng: float}
     */
    private function point(Request $request): array
    {
        $point = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return ['lat' => (float) $point['lat'], 'lng' => (float) $point['lng']];
    }

    /**
     * @param  array{lat: float, lng: float}  $point
     */
    private function state(array $point, ?AreaDemandRequest $request, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => '',
            'data' => [
                'available' => AreaDemand::enabled(),
                'requested' => $request !== null,
                ...AreaDemand::point($point['lat'], $point['lng']),
                'created_at' => $request?->created_at?->toIso8601String(),
            ],
        ], $status);
    }

    private function refuse(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code], $status);
    }
}
