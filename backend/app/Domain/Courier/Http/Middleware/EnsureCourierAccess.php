<?php

namespace App\Domain\Courier\Http\Middleware;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 7.2, A-M8): `courier.access`, the gate of every /courier/* route, after the auth and
 * flag middleware. A courier is whoever may deliver in their store: a holder of deliveries.manage (the courier role)
 * or of orders.assign_courier (an owner or manager standing in as a courier). Anyone else: 403 `not_courier`.
 * Whether a delivery is the caller's own is the handler's (another courier's reads as 404).
 */
class EnsureCourierAccess
{
    public const REASON = 'not_courier';

    public const MESSAGE = 'Bu hisob kuryer sifatida ishlay olmaydi.';

    /** Any one of these lets a member of staff act as a courier */
    public const PERMISSIONS = [Permission::DELIVERIES_MANAGE, Permission::ORDERS_ASSIGN_COURIER];

    public function __construct(
        protected PermissionService $permissions,
    ) {}

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && self::allows($this->permissions, $user)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => self::MESSAGE,
            'data' => ['reason' => self::REASON],
        ], 403);
    }

    public static function allows(PermissionService $permissions, User $user): bool
    {
        // A terminal PIN session whose terminal is gone holds nothing (as EnsureUserHasPermission)
        if ($permissions->actingBranchId($user) === PermissionService::NO_BRANCH) {
            return false;
        }
        foreach (self::PERMISSIONS as $permission) {
            if ($permissions->has($user, $permission)) {
                return true;
            }
        }

        return false;
    }
}
