<?php

namespace App\Http\Controllers\Api\V1\Device;

use App\Enums\DeviceType;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use App\Models\Branch;
use App\Models\Device;
use App\Models\User;
use App\Services\Auth\AuthTokenException;
use App\Services\Auth\DevicePairingService;
use App\Services\Auth\DeviceService;
use App\Services\Auth\PermissionService;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A store's devices for its owner and managers (devices.view / devices.manage): the terminals and the staff's app
 * installs, pairing codes for new terminals, renaming and revoking. A branch manager sees and manages only their
 * branch's devices, and nobody sees the app installs of people ranked as high as them or higher (a manager never
 * sees the owner's phone). Another store's device is simply not found.
 */
#[Group('Owner: devices', "Restoran qurilmalari: terminal ulash kodi, nomini o'zgartirish, o'chirish (ega, menejer).")]
class StoreDeviceController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected PermissionService $permissions,
        protected DeviceService $devices,
        protected DevicePairingService $pairing,
    ) {}

    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<array{uuid: string, type: string, name: string, platform: string|null, app_version: string|null, store_id: int|null, branch_id: int|null, user: array{id: int, name: string, role: string}|null, has_push_token: bool, last_seen_at: string|null, revoked_at: string|null, created_at: string|null}>}')]
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'type' => ['nullable', Rule::enum(DeviceType::class)],
            'include_revoked' => 'nullable|boolean',
        ]);

        /** @var User $user */
        $user = $request->user();

        $devices = $this->visible($user)
            ->with('user:id,name,role')
            ->when($request->filled('type'), fn (Builder $query) => $query->where('type', $request->input('type')))
            ->when(!$request->boolean('include_revoked'), fn (Builder $query) => $query->whereNull('revoked_at'))
            ->latest('id')
            ->limit(500)
            ->get();

        return $this->success($devices->map->toPublicArray());
    }

    public function update(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|min:1|max:100']);

        /** @var User $user */
        $user = $request->user();
        $device = $this->findManageable($user, $uuid);
        if (!$device) {
            return $this->error('Qurilma topilmadi.', [], 404);
        }

        $this->devices->rename($device, $data['name'], $user);

        return $this->success($device->toPublicArray(), 'Qurilma nomi o\'zgartirildi.');
    }

    /**
     * Revoke a device
     *
     * The device, its token and every session on it stop working at once. Wave M5 S1: a till that last reported
     * offline operations it has not sent yet (`sync.pending_ops`) is not revoked at once: 409 `pending_ops` with the
     * count and a warning; send `confirm_pending: true` to revoke it all the same (the operations stay on the till
     * and no longer arrive by themselves). The audit row `device.revoked` keeps the count.
     */
    #[ApiDocResponse(409, 'The till has unsent offline operations: confirm with confirm_pending (pending_ops)', type: 'array{success: false, message: string, data: array{reason: string, pending_ops: int, oldest_op_at: string|null}}')]
    public function revoke(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['confirm_pending' => 'nullable|boolean']);

        /** @var User $user */
        $user = $request->user();
        $device = $this->findManageable($user, $uuid);
        if (!$device) {
            return $this->error('Qurilma topilmadi.', [], 404);
        }

        $confirmed = (bool) ($data['confirm_pending'] ?? false);
        $pending = $this->devices->pendingOps($device);
        if ($pending > 0 && !$confirmed) {
            return $this->error(DeviceService::pendingOpsWarning($pending), [
                'reason' => 'pending_ops',
                'pending_ops' => $pending,
                'oldest_op_at' => $device->sync_oldest_op_at?->toJSON(),
            ], 409);
        }

        $this->devices->revoke($device, $user, false, $confirmed);

        return $this->success($device->refresh()->toPublicArray(), "Qurilma o'chirildi. Undagi xodimlar endi bu qurilmada ishlay olmaydi.");
    }

    /**
     * POST /owner/devices/pairing-codes {type: pos|kds|display, branch_id?, name?, till_uuid?}: a one-time code for a terminal.
     *
     * `code` is 8 characters shown as ABCD-EFGH (digits and capitals without I, L, O, U); it lasts AUTH_PAIRING_CODE_TTL
     * minutes and works once. P6-14: a `display` (customer display / "ready numbers" board) is free (never counts toward
     * the plan's devices), needs a branch (`branch_id`) with the `customer_display` or `queue_calling` module, and may
     * follow one till (`till_uuid`: a POS terminal of that branch; without it the display shows the branch's latest cart).
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: array{code: string, expires_at: string, type: string, branch_id: int|null}}')]
    public function createPairingCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_map(fn (DeviceType $type) => $type->value, DeviceType::terminals()))],
            'branch_id' => 'nullable|integer',
            'name' => 'nullable|string|max:100',
            'till_uuid' => 'nullable|uuid',
        ]);

        /** @var User $user */
        $user = $request->user();
        $store = $user->store;
        if (!$store) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        // A branch manager pairs terminals for their own branch only
        $branchId = $data['branch_id'] ?? ($this->permissions->isBranchScoped($user) ? $user->branch_id : null);
        $branch = $branchId !== null ? Branch::where('store_id', $store->id)->whereKey($branchId)->first() : null;

        if (($branchId !== null && !$branch) || !$this->permissions->allows($user, Permission::DEVICES_MANAGE, $branch ?? $store)
            || ($branch === null && $this->permissions->isBranchScoped($user))) {
            return $this->error("Noto'g'ri filial tanlandi.", [], 422);
        }

        // P4-21: a KDS needs the plan's kds; while the subscription is locked only up to the plan's terminals (a
        // broken till is still replaced). 403 plan_feature_missing / device_limit
        app(\App\Services\Finance\Billing\Entitlements::class)->assertCanPair($store, DeviceType::from($data['type']));
        // P6-11: a KDS needs the branch's kds module (the store's: on for at least one branch); 403 module_disabled
        if ($data['type'] === DeviceType::KDS->value) {
            $modules = app(\App\Domain\Pos\Setup\PosModules::class);
            $branch !== null
                ? $modules->assertEnabled($branch, \App\Domain\Pos\Setup\PosModule::KDS)
                : $modules->assertEnabledInStore((int) $store->id, \App\Domain\Pos\Setup\PosModule::KDS);
        }

        // P6-14: a display belongs to one branch (it shows that branch's numbers); it may follow one of its tills
        $till = null;
        if ($data['type'] === DeviceType::DISPLAY->value) {
            if ($branch === null) {
                return $this->error('Mijoz ekrani uchun filialni tanlang.', ['reason' => 'branch_required'], 422);
            }
            $modules = app(\App\Domain\Pos\Setup\PosModules::class);
            if (!$modules->enabled($branch, \App\Domain\Pos\Setup\PosModule::CUSTOMER_DISPLAY)) {
                $modules->assertEnabled($branch, \App\Domain\Pos\Setup\PosModule::QUEUE_CALLING);
            }
            if (filled($data['till_uuid'] ?? null)) {
                $till = $this->tillOf($store->id, $branch->id, (string) $data['till_uuid']);
                if ($till === null) {
                    return $this->error('Kassa topilmadi: u shu filialning ulangan kassasi bo\'lishi kerak.', ['reason' => 'till_not_found'], 422);
                }
            }
        }

        try {
            $result = $this->pairing->createCode($store, $branch, DeviceType::from($data['type']), $data['name'] ?? null, $user, $till);
        } catch (AuthTokenException $e) {
            return $this->error($e->getMessage(), $e->data(), $e->status);
        }

        return $this->success([
            'code' => $result['code'],
            'expires_at' => $result['expires_at']->toIso8601String(),
            'type' => $data['type'],
            'branch_id' => $branch?->id,
        ], 'Ulash kodi yaratildi. Uni qurilmada kiriting.', 201);
    }

    /**
     * A live POS terminal of the branch (P6-14: the till a customer display follows).
     */
    private function tillOf(int $storeId, int $branchId, string $uuid): ?Device
    {
        return Device::query()
            ->where('store_id', $storeId)
            ->where('type', DeviceType::POS->value)
            ->where('uuid', $uuid)
            ->whereNull('revoked_at')
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->first();
    }

    /**
     * @return Builder<Device>
     */
    private function visible(User $user): Builder
    {
        return $this->devices->withinRankOf(Device::query(), $user)
            ->where('store_id', $user->store_id)
            ->when($this->permissions->isBranchScoped($user), fn (Builder $query) => $query->where('branch_id', $user->branch_id));
    }

    private function findManageable(User $user, string $uuid): ?Device
    {
        $device = $this->visible($user)->where('uuid', $uuid)->whereNull('revoked_at')->first();

        return $device && $this->devices->canManage($user, $device) ? $device : null;
    }
}
