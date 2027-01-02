<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Enums\AgentPhoto;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Places\PlaceDraft;
use App\Domain\Agents\Places\PlacePhotos;
use App\Domain\Agents\Places\PlaceSteps;
use App\Domain\Agents\Places\SimilarPlaces;
use App\Enums\StoreFormat;
use App\Http\Requests\Admin\AdminRules;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** The agents' app: a place from its first letter until it is sent to the office. */
#[Group('RIZQIM agent', 'RIZQIM agenti: joylar, rozilik, ochish.')]
class AgentDraftController extends AgentController
{
    /**
     * Places like the one being typed
     *
     * Five at most: their name, address and whether they are RIZQIM's (`ulangan`) or reserved (`band`). Never whose.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::SIMILAR . '}')]
    #[ApiDocResponse(422, 'name_short', type: AgentShapes::ERROR)]
    public function similar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'lat' => 'nullable|required_with:lng|numeric|between:-90,90',
            'lng' => 'nullable|required_with:lat|numeric|between:-180,180',
        ], UzValidation::messages());

        return $this->success(['places' => SimilarPlaces::find($this->agent($request), $data['name'], isset($data['lat']) ? (float) $data['lat'] : null, isset($data['lng']) ? (float) $data['lng'] : null)]);
    }

    /**
     * Save the draft
     *
     * The uuid is made on the phone; sending the same again changes nothing. `version`: the one the phone has, null for a new place
     * (then `name` and `kind` are required). Any part may be left out and stays as it was; `menu` and `work` are replaced whole. Another
     * `owner_phone` after the consent ends that consent.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(409, 'version_changed (with the place as it is), not_editable, place_exists', type: AgentShapes::ERROR_VERSION)]
    #[ApiDocResponse(429, 'too_many_places', type: AgentShapes::ERROR)]
    public function update(Request $request, string $uuid, PlaceDraft $draft): JsonResponse
    {
        $data = $request->validate([
            'version' => 'nullable|integer|min:1',
            'name' => 'required_without:version|string|min:1|max:120',
            'kind' => ['required_without:version', Rule::enum(StoreFormat::class)],
            'point' => 'nullable|array',
            'point.lat' => 'required_with:point|numeric|between:-90,90',
            'point.lng' => 'required_with:point|numeric|between:-180,180',
            // Where the phone itself was, when it said so
            'point.seen_lat' => 'nullable|required_with:point.seen_lng|numeric|between:-90,90',
            'point.seen_lng' => 'nullable|required_with:point.seen_lat|numeric|between:-180,180',
            'point.seen_accuracy_m' => 'nullable|integer|min:0|max:100000',
            'address' => 'nullable|string|max:255',
            'district_id' => UzValidation::rowId(),
            'owner_name' => 'nullable|string|max:120',
            'owner_phone' => 'nullable|string|max:20',
            'tin' => ['nullable', 'string', 'regex:/^\d{9}$/'],
            'menu' => 'nullable|array|list|max:' . AgentPlace::MENU_MAX,
            'menu.*.key' => 'required|string|max:40|distinct',
            'menu.*.name' => 'required|string|max:120',
            'menu.*.price' => 'nullable|numeric|min:0|max:100000000|decimal:0,2',
            'menu.*.category_id' => UzValidation::rowId(),
            'work' => 'nullable|array',
            'work.delivery' => 'required_with:work|boolean',
            'work.pickup' => 'required_with:work|boolean',
            'work.delivery_fee' => 'nullable|numeric|min:0|max:1000000|decimal:0,2',
            'work.open' => 'nullable|date_format:H:i',
            'work.close' => 'nullable|date_format:H:i',
            'work.staff' => 'nullable|array',
            'work.staff.self' => 'required_with:work.staff|boolean',
            'work.staff.name' => 'nullable|string|max:120',
            'work.staff.phone' => 'nullable|string|max:20',
        ], UzValidation::messages());

        return $this->placeNow($draft->save($this->agent($request), strtolower($uuid), $data));
    }

    /**
     * Put a picture
     *
     * `outside`: while the place may be edited; `stand` (the QR stand): after the office has approved it. Replaces the one before.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(409, 'not_editable, not_approved', type: AgentShapes::ERROR)]
    #[ApiDocResponse(422, 'picture_unreadable', type: AgentShapes::ERROR)]
    public function photo(Request $request, string $uuid, PlacePhotos $photos): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(AgentPhoto::class)],
            'photo' => 'required|file|max:5120|mimes:jpg,jpeg,png,webp',
        ], UzValidation::messages());

        return $this->placeNow($photos->put($this->agent($request), $this->ownPlace($request, $uuid), AgentPhoto::from((string) $data['kind']), (string) $request->file('photo')?->getContent()));
    }

    /**
     * The picture itself
     *
     * `kind`: outside or stand.
     */
    #[ApiDocResponse(200, type: 'string', format: 'binary', mediaType: 'image/jpeg', description: 'The picture')]
    #[ApiDocResponse(404, 'not_found', type: AgentShapes::ERROR)]
    public function showPhoto(Request $request, string $uuid, string $kind): Response
    {
        $jpeg = PlacePhotos::read($this->ownPlace($request, $uuid), AgentPhoto::from($kind)) ?? throw AgentRefusal::notFound();

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Send to the office
     *
     * 422 `incomplete` names what is missing. An Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(409, 'not_editable, reservation_over', type: AgentShapes::ERROR)]
    #[ApiDocResponse(422, 'incomplete', type: AgentShapes::ERROR_INCOMPLETE)]
    public function submit(Request $request, string $uuid, PlaceSteps $steps): JsonResponse
    {
        return $this->placeNow($steps->submit($this->agent($request), $this->ownPlace($request, $uuid)));
    }

    /**
     * Give a place up
     *
     * The restaurant's owner may then agree with another agent at once. Giving up twice is fine.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(409, 'already_open, sent', type: AgentShapes::ERROR)]
    public function giveUp(Request $request, string $uuid, PlaceSteps $steps): JsonResponse
    {
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->placeNow($steps->giveUp($this->agent($request), $this->ownPlace($request, $uuid), $data['reason']));
    }

    /** The owner of an application from the site has been called */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(409, 'not_lead', type: AgentShapes::ERROR)]
    public function contacted(Request $request, string $uuid, PlaceSteps $steps): JsonResponse
    {
        return $this->placeNow($steps->contacted($this->agent($request), $this->ownPlace($request, $uuid)));
    }

    /** The restaurant would like a till (POS): a task for the office, once */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    public function posWanted(Request $request, string $uuid, PlaceSteps $steps): JsonResponse
    {
        return $this->placeNow($steps->posWanted($this->agent($request), $this->ownPlace($request, $uuid)));
    }
}
