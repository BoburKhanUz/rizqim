<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Auth\RolePermissions;
use App\Services\Auth\StaffPinService;
use App\Support\Money;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Staff access for a store: terminal PINs (staff.pin), roles (staff.manage) and the store's permission overrides
 * (permissions.manage). Only people of the caller's own store are ever found; anyone else is a 404.
 */
#[Group('Owner: staff access', "Xodim PIN kodi, roli va do'kon ruxsatlari jadvali.")]
class StaffAccessController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected PermissionService $permissions,
        protected StaffPinService $pins,
        protected AuditLogger $audit,
    ) {}

    /**
     * PUT /owner/staff/{id}/pin {pin}
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{user_id: int, staff_code: string|null, pin_set_at: string|null}}')]
    public function setPin(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['pin' => 'required|string']);

        /** @var User $actor */
        $actor = $request->user();
        $target = $this->storeUser($actor, $id);

        if (!$target || !$this->pins->canManagePin($actor, $target)) {
            return $this->error('Xodim topilmadi', [], 404);
        }

        try {
            $this->pins->setPin($target, (string) $data['pin'], $actor);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), ['errors' => ['pin' => [$e->getMessage()]]], 422);
        }

        return $this->success([
            'user_id' => $target->id,
            'staff_code' => $target->staff_code,
            'pin_set_at' => $target->pin_set_at?->toIso8601String(),
        ], "PIN o'rnatildi.");
    }

    /**
     * DELETE /owner/staff/{id}/pin: the person can no longer sign in on terminals until a new PIN is set.
     */
    public function resetPin(Request $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = $this->storeUser($actor, $id);

        if (!$target || !$this->pins->canManagePin($actor, $target)) {
            return $this->error('Xodim topilmadi', [], 404);
        }

        $this->pins->resetPin($target, $actor);

        return $this->success(null, "PIN o'chirildi.");
    }

    /**
     * PUT /owner/staff/{id}/role {role, branch_id?}: owner only (staff.manage); never the owner's own account.
     *
     * 409 `data.reason` = `courier_has_deliveries` in a store with `courier_app`, as for a removal: a delivery of theirs is not over,
     * or the food of a cancelled order is still with them. Another role ends the courier's shift; what they owe the store stays on
     * their cash account.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{id: int, name: string, role: \App\Enums\UserRole, branch_id: int|null}}')]
    #[ApiDocResponse(409, 'courier_has_deliveries', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function updateRole(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_map(fn (UserRole $role) => $role->value, UserRole::assignableStaffRoles()))],
            'branch_id' => 'nullable|integer',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $target = $this->storeUser($actor, $id);

        if (!$target || $target->is($actor) || !$target->role->isStoreStaff() || $target->role === UserRole::OWNER
            || !$this->permissions->allows($actor, Permission::STAFF_MANAGE, $target)) {
            return $this->error('Xodim topilmadi', [], 404);
        }

        $branchId = array_key_exists('branch_id', $data) ? $data['branch_id'] : $target->branch_id;
        if ($branchId !== null && !Branch::where('store_id', $actor->store_id)->whereKey($branchId)->exists()) {
            return $this->error("Noto'g'ri filial tanlandi.", [], 422);
        }

        $changed = $target->role->value !== $data['role'];
        // One transaction with the users row locked first, as a removal (OwnerEmployeeController::destroy)
        $target = DB::transaction(function () use ($target, $data, $branchId, $changed) {
            $locked = User::query()->whereKey($target->id)->where('store_id', $target->store_id)->lockForUpdate()->first();
            if ($locked === null || ($changed && $this->foodInHand($locked))) {
                return $locked === null ? null : false;
            }
            // The change is written to the audit log by the User observer (App\Providers\AccessServiceProvider)
            $locked->update(['role' => $data['role'], 'branch_id' => $branchId]);

            return $locked;
        });
        if ($target === null) {
            return $this->error('Xodim topilmadi', [], 404);
        }
        if ($target === false) {
            return $this->error("Kuryerda yakunlanmagan yetkazish bor. Avval uni boshqa kuryerga bering yoki yakunlang.", ['reason' => 'courier_has_deliveries'], 409);
        }
        if ($changed) {
            // Offers to somebody who is no courier any more would go nowhere
            app(CourierShifts::class)->endByStaff((int) $target->id, (int) $target->store_id, $actor);
        }

        return $this->success($target->only(['id', 'name', 'role', 'branch_id']), "Xodim roli o'zgartirildi.");
    }

    /** Something they have not delivered, or the food of a cancelled order they have not brought back. */
    private function foodInHand(User $staff): bool
    {
        if (Delivery::unfinishedWith($staff)) {
            return true;
        }
        $cash = Features::enabledInRequest(Features::COURIER_APP, (int) $staff->store_id) ? app(CourierCashBook::class)->outstanding((int) $staff->id, (int) $staff->store_id) : null;

        return $cash !== null && !Money::of($cash['held'])->isZero();
    }

    /**
     * The store's permission matrix
     *
     * GET /owner/permissions (permissions.manage; not from a terminal PIN session). `roles`: owner (`editable: false`,
     * its set is fixed), then manager, cashier, waiter, cook, courier (`editable: true`), each with its Uzbek `label`.
     * `permissions`: every permission `key` (e.g. `orders.discount`, `pos.reprint_bill`, `pos.cash_in_out`) with its
     * Uzbek `label`; `grantable: false` ones (orders.refund, finance.manage, settings.manage, zones.manage,
     * staff.manage, audit.view, permissions.manage) stay the owner's and can only be taken away from a role, never
     * granted. `grantable_roles`: the roles the permission may be granted to (empty for a `grantable: false` one; every
     * editable role for most; `["manager"]` for `costs.view` and `costs.manage`: cost and profit never go to the floor
     * roles, a grant to one of them is refused with 422, so the screen shows those cells as fixed). `matrix`: this store's effective set, role => permission key => allowed (every role and every key
     * present). `defaults`: the same shape for the role defaults (RolePermissions; docs/AUTH.md): a cell that differs
     * from it is this store's override. 403 `store_required` for an account without a store.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{roles: list<array{role: \'owner\'|\'manager\'|\'cashier\'|\'waiter\'|\'cook\'|\'courier\', label: string, editable: bool}>, permissions: list<array{key: string, label: string, grantable: bool, grantable_roles: list<string>}>, matrix: array<string, array<string, bool>>, defaults: array<string, array<string, bool>>}}')]
    public function permissions(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if ($actor->store === null) {
            return $this->noStore();
        }

        return $this->success([
            'roles' => array_map(fn (UserRole $role) => [
                'role' => $role->value,
                'label' => $role->labelUz(),
                'editable' => $role !== UserRole::OWNER,
            ], [UserRole::OWNER, ...RolePermissions::overridableRoles()]),
            'permissions' => array_map(fn (Permission $permission) => [
                'key' => $permission->value,
                'label' => $permission->label(),
                'grantable' => $permission->isGrantable(),
                'grantable_roles' => array_values(array_map(
                    fn (UserRole $role) => $role->value,
                    array_filter(RolePermissions::overridableRoles(), fn (UserRole $role) => $permission->isGrantableTo($role)),
                )),
            ], Permission::cases()),
            'matrix' => $this->permissions->matrix((int) $actor->store_id),
            'defaults' => $this->permissions->matrix(null),
        ]);
    }

    /**
     * Change one cell of the matrix
     *
     * PUT /owner/permissions {role, permission, allowed} (permissions.manage). `role`: manager, cashier, waiter, cook or
     * courier (the owner's set is fixed: 422). `permission`: a permission key. `allowed`: true grants it to the role in
     * this store, false takes it away, null puts the role's default back (sending the default itself is the same as
     * null). Granting a non-grantable permission, or a permission to a role outside its `grantable_roles` (a cost
     * permission to anybody but a manager): 422. Audited (`permissions.changed`) when the cell changes; takes
     * effect at once for every staff member of that role, terminal PIN sessions included. Answers the cell as it is
     * now (`allowed`: the effective value).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{role: \'manager\'|\'cashier\'|\'waiter\'|\'cook\'|\'courier\', permission: string, allowed: bool}}')]
    public function updatePermission(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_map(fn (UserRole $role) => $role->value, RolePermissions::overridableRoles()))],
            'permission' => ['required', Rule::enum(Permission::class)],
            'allowed' => 'present|nullable|boolean',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $store = $actor->store;
        if ($store === null) {
            return $this->noStore();
        }

        $role = UserRole::from($data['role']);
        $permission = Permission::from($data['permission']);
        $allowed = $data['allowed'] === null ? null : (bool) $data['allowed'];

        // An owner-only permission, or a cost permission for anybody but a manager (A1)
        if ($allowed === true && !$permission->isGrantableTo($role)) {
            return $this->error($permission->notGrantableMessage(), [], 422);
        }

        $change = $this->permissions->setOverride($store, $role, $permission, $allowed, $actor);

        if ($change['before'] !== $change['after']) {
            $this->audit->record('permissions.changed', $store, ['allowed' => $change['before']], ['allowed' => $change['after']], [
                'role' => $role->value,
                'permission' => $permission->value,
                'reset_to_default' => $allowed === null,
            ], ['actor' => $actor, 'store_id' => $actor->store_id, 'branch_id' => null]);
        }

        return $this->success([
            'role' => $role->value,
            'permission' => $permission->value,
            'allowed' => $change['after'],
        ], "Ruxsat saqlandi.");
    }

    /**
     * The permission matrix is the caller's own store's: a superadmin (no store) is refused here and changes a store's
     * permissions in the panel instead.
     */
    private function noStore(): JsonResponse
    {
        return $this->error("Ruxsatlar jadvali faqat do'kon hisobidan boshqariladi.", ['reason' => 'store_required'], 403);
    }

    private function storeUser(User $actor, int $id): ?User
    {
        if ($actor->store_id === null) {
            return null;
        }

        return User::where('store_id', $actor->store_id)->whereKey($id)->first();
    }
}
