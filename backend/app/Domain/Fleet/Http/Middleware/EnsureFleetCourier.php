<?php

namespace App\Domain\Fleet\Http\Middleware;

use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\FleetRefusal;
use App\Domain\Fleet\FleetShifts;
use App\Domain\Fleet\FleetWall;
use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `fleet.courier`, the gate of /fleet/courier/*: a RIZQIM courier's own account and no other (403 `not_courier`, the staff of a
 * store included), asked for its state at every request. Not approved yet: 403 `fleet_not_approved`, but for the routes that say
 * `fleet.courier:new`. Blocked, or all of it switched off: 401, but for whoever has food with them, or may have (Fleet::mayFinish).
 * They finish that delivery and nothing else (FleetWall::finishes; 404 for the rest).
 */
class EnsureFleetCourier
{
    public const NEW_TOO = 'new';

    public function __construct(private readonly FleetCouriers $couriers, private readonly FleetShifts $shifts) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $who = null): Response
    {
        $user = $request->user();
        if (!$user instanceof User || $user->role !== UserRole::FLEET_COURIER) {
            throw CourierRefusal::notCourier();
        }
        $state = $this->couriers->state((int) $user->id);
        $shut = $state === FleetCourierState::BLOCKED || !Fleet::enabled();
        if ($state === null || ($shut && !Fleet::mayFinish((int) $user->id))) {
            throw new AuthenticationException('Unauthenticated.', ['sanctum']);
        }
        if ($shut && !FleetWall::finishes((string) $request->route()?->uri())) {
            // Not a 401: their session is good for what they still have to bring
            throw CourierRefusal::notFound();
        }
        if ($state === FleetCourierState::NEW && $who !== self::NEW_TOO) {
            throw FleetRefusal::notApproved();
        }
        $this->shifts->heard((int) $user->id);

        return $next($request);
    }
}
