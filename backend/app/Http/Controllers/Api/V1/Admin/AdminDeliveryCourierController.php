<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Courier\Http\Requests\CourierDeliveriesRequest;
use App\Domain\Courier\Http\Requests\CourierEarningsRequest;
use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\FleetEarnings;
use App\Domain\Fleet\Models\FleetCourier;
use App\Domain\Fleet\Models\FleetShift;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Fleet\Models\FleetZone;
use App\Domain\Fleet\Payouts\FleetPayouts;
use App\Domain\Pos\Booking\UzPhone;
use App\Enums\AdminPermission;
use App\Enums\UserRole;
use App\Http\Requests\Admin\AdminRules;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\AdminPermissionService;
use App\Services\Admin\AdminPii;
use App\Services\Admin\Customers\CustomerFormat;
use App\Services\Admin\Customers\UserDirectory;
use App\Support\Money;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * PHASE8 2D: Yetkazish → Kuryerlar: RIZQIM's own couriers. The contract is on paper, so the team adds a courier by name and phone.
 * Reads need admin.delivery.view, changes admin.couriers.manage and a step-up; App\Domain\Fleet\FleetCouriers makes and audits them
 * (fleet.courier_registered, _saved, _approved, _blocked, _zone). Phones are masked unless admin.pii.view; what a courier earns is null
 * without admin.finance.view or admin.payouts.approve. Off (FLEET_ENABLED): 404.
 */
#[Group('Admin')]
class AdminDeliveryCourierController extends AdminController
{
    private const ROW = 'id: int, name: string, phone: string|null, state: \App\Domain\Fleet\Enums\FleetCourierState, state_label: string, account_blocked: bool, zone: array{id: int, name: string}|null, on_shift: bool, finishing: bool, unpaid: string|null, created_at: string|null';

    private const CARD = 'array{' . self::ROW . ', block_reason: string|null, earnings: array{from: string, to: string, total: string|null, paid: string|null, unpaid: string|null, deliveries: int}}';

    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    public function __construct(
        private readonly FleetCouriers $couriers,
        private readonly AdminPii $pii,
        private readonly AdminPermissionService $permissions,
    ) {}

    /**
     * RIZQIM's couriers
     *
     * Newest first, cursor pages (`per_page` 1–100, default 30). `state`: new, approved, blocked; `q`: a part of the name, or a phone
     * (without admin.pii.view only the whole number). `unpaid`: earned and not transferred yet. `finishing`: blocked, and still
     * bringing the food they had with them. `account_blocked`: blocked under Mijozlar, which makes `state` blocked too. `counts`: couriers
     * by state.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<array{' . self::ROW . '}>, next_cursor: string|null, counts: array{new: int, approved: int, blocked: int}}}')]
    public function index(Request $request, UserDirectory $directory): JsonResponse
    {
        $filters = $request->validate([
            'q' => 'nullable|string|min:2|max:100',
            'state' => ['nullable', Rule::enum(FleetCourierState::class)],
            'per_page' => 'nullable|integer|min:1|max:100',
            'cursor' => 'nullable|string|max:500',
        ], UzValidation::messages());
        $q = trim((string) ($filters['q'] ?? ''));
        $phone = $q === '' ? null : $directory->phoneMatch($this->member($request), $q);

        $page = FleetCourier::query()->with('courier:id,name,phone,blocked_at')
            ->when(isset($filters['state']), fn (Builder $rows) => $rows->inState(FleetCourierState::from($filters['state'])))
            ->when($q !== '', fn (Builder $rows) => $rows->whereHas('courier', fn (Builder $user) => $user->where(function (Builder $match) use ($q, $phone) {
                $match->whereRaw('lower(name) like ?', ['%' . CustomerFormat::like($q) . '%']);
                if ($phone !== null) {
                    $match->orWhere($phone);
                }
            })))
            ->orderByDesc('id')->cursorPaginate((int) ($filters['per_page'] ?? 30));

        return $this->success([
            'data' => $this->rows($request, $page->getCollection()),
            'next_cursor' => $page->nextCursor()?->encode(),
            'counts' => array_map(fn (FleetCourierState $state) => FleetCourier::query()->inState($state)->count(), array_column(FleetCourierState::cases(), null, 'value')),
        ]);
    }

    /**
     * One courier
     *
     * The row, why they are blocked, and `earnings` of the Tashkent days `from`..`to` (left out: the last 30; 90 at most: 422).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(404, 'No such courier (not_found)', type: self::ERROR)]
    public function show(CourierEarningsRequest $request, int $id): JsonResponse
    {
        return $this->card($request, $id);
    }

    /**
     * Add a courier
     *
     * `name`, `phone` (however typed) and, if it is known, `zone_id`. Not approved yet. 409 `courier_exists` with `courier_id`: the phone
     * has a RIZQIM courier already.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(409, 'The phone has a courier (courier_exists)', type: 'array{success: false, message: string, code: string, data: array{reason: string, courier_id: int}}')]
    public function store(Request $request): JsonResponse
    {
        $data = $this->person($request, ['zone_id' => ['nullable', 'integer', Rule::exists('fleet_zones', 'id')]]);

        $result = $this->couriers->add($data['name'], $data['phone'], isset($data['zone_id']) ? (int) $data['zone_id'] : null, $this->member($request));
        if (!$result['added']) {
            return $this->taken($result['courier']);
        }

        return $this->done($request, (int) $result['courier']->id, "Kuryer qo'shildi. Ishlashi uchun uni tasdiqlang.");
    }

    /**
     * Correct a courier's name and phone
     *
     * `name`; `phone` left out: as it is (a masked one is never sent back). Another phone signs them out everywhere, and the one before is
     * free. 409 `courier_exists` as for a new courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(409, 'Another courier has the phone (courier_exists)', type: 'array{success: false, message: string, code: string, data: array{reason: string, courier_id: int}}')]
    public function update(Request $request, int $id): JsonResponse
    {
        $courier = $this->courier($id);
        if ($courier === null) {
            return $this->missing();
        }
        $data = $this->person($request, [], $request->has('phone'));
        $result = $this->couriers->correct($courier, $data['name'], $data['phone'] ?? null, $this->member($request));

        return $result['saved'] ? $this->done($request, $id, 'Saqlandi.') : $this->taken($result['courier']);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed> name, phone (unless $phone is false) and what $rules ask
     */
    private function person(Request $request, array $rules = [], bool $phone = true): array
    {
        if ($phone) {
            $request->merge(['phone' => UzPhone::normalize(is_string($request->input('phone')) ? $request->input('phone') : null)]);
        }

        return $request->validate(['name' => 'required|string|min:2|max:100'] + ($phone ? ['phone' => 'required|string'] : []) + $rules,
            UzValidation::messages(['name.*' => 'Kuryerning ismini yozing.', 'phone.required' => "Telefon raqami noto'g'ri. Masalan: +998 90 123 45 67.", 'zone_id.*' => 'Hudud topilmadi.']));
    }

    private function taken(User $courier): JsonResponse
    {
        return $this->refuse('Bu telefon raqamli kuryer allaqachon bor.', 'courier_exists', 409, ['courier_id' => (int) $courier->id]);
    }

    private function courier(int $id): ?User
    {
        return User::query()->whereKey($id)->where('role', UserRole::FLEET_COURIER->value)->whereIn('id', FleetCourier::query()->select('courier_id'))->first();
    }

    /**
     * Approve a courier
     *
     * New, or blocked (which lets them in again). From now on they sign in and take orders of their zone.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->change($request, $id, fn (User $courier) => $this->couriers->approve($courier, $this->member($request)), 'Kuryer tasdiqlandi.');
    }

    /**
     * Block a courier
     *
     * `reason` required. They are signed out of every phone at once and what they had not picked up goes back to its restaurant. Whoever
     * has food with them brings it first (`finishing`), and is signed out then; whoever had accepted an order is signed out an hour
     * later, and can do nothing meanwhile but say that the food had already left with them.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    public function block(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->change($request, $id, fn (User $courier) => $this->couriers->block($courier, $this->member($request), $data['reason']), 'Kuryer bloklandi.');
    }

    /**
     * Where a courier works
     *
     * `zone_id`, or null: nowhere, and no order is offered to them.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    public function zone(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['zone_id' => ['present', 'nullable', 'integer', Rule::exists('fleet_zones', 'id')]], UzValidation::messages(['zone_id.*' => 'Hudud topilmadi.']));

        return $this->change($request, $id, fn (User $courier) => $this->couriers->setZone($courier, $data['zone_id'] === null ? null : (int) $data['zone_id'], $this->member($request)), 'Saqlandi.');
    }

    /** @param  \Closure(User): void  $change */
    private function change(Request $request, int $id, \Closure $change, string $message): JsonResponse
    {
        $courier = $this->courier($id);
        if ($courier === null) {
            return $this->missing();
        }
        $change($courier);

        return $this->done($request, $id, $message);
    }

    /** App\Domain\Fleet\FleetCouriers has recorded what changed, in the transaction of the change. */
    private function done(Request $request, int $id, string $message): JsonResponse
    {
        AdminAudit::for($request)->skip();

        return $this->card($request, $id, $message);
    }

    private function card(Request $request, int $id, string $message = ''): JsonResponse
    {
        $courier = FleetCourier::query()->with('courier:id,name,phone,blocked_at')->where('courier_id', $id)->first();
        if ($courier === null) {
            return $this->missing();
        }
        // The days are the card's to be asked for; a change answers those of the last 30
        $days = $request->isMethod('GET') ? $request : new Request();
        [$from, $to] = CourierDeliveriesRequest::days($days->input('from'), $days->input('to'), FleetTariff::TIMEZONE);
        $earned = app(FleetEarnings::class)->between($id, $from, $to);
        $hidden = $this->seesPay($request) ? [] : ['total' => null, 'paid' => null, 'unpaid' => null];

        return $this->success($this->rows($request, new Collection([$courier]))[0] + [
            'block_reason' => $courier->state === FleetCourierState::BLOCKED ? $this->couriers->blockReason($id) : null,
            'earnings' => ['from' => $from->toDateString(), 'to' => $to->toDateString()]
                + $hidden + ['total' => $earned['total'], 'paid' => $earned['paid'], 'unpaid' => $earned['unpaid'], 'deliveries' => $earned['deliveries']],
        ], $message);
    }

    /**
     * @param  Collection<int, FleetCourier>  $couriers  with courier loaded
     * @return list<array<string, mixed>>
     */
    private function rows(Request $request, Collection $couriers): array
    {
        $ids = array_values($couriers->map(fn (FleetCourier $courier) => $courier->courier_id)->all());
        $zones = FleetZone::query()->whereIn('id', $couriers->pluck('zone_id')->filter())->pluck('name', 'id');
        $working = FleetShift::query()->open()->whereIn('courier_id', $ids)->pluck('courier_id')->flip();
        $owed = $this->seesPay($request) ? app(FleetPayouts::class)->owed($ids) : null;

        return array_values($couriers->map(fn (FleetCourier $courier) => [
            'id' => $courier->courier_id,
            'name' => (string) $courier->courier?->name,
            'phone' => $this->pii->phone($this->member($request), $courier->courier?->phone, 'user', $courier->courier_id),
            'state' => $courier->shown()->value,
            'state_label' => $courier->shown()->label(),
            'account_blocked' => $courier->courier?->blocked_at !== null,
            'zone' => $courier->zone_id === null ? null : ['id' => $courier->zone_id, 'name' => (string) ($zones[$courier->zone_id] ?? '')],
            'on_shift' => $working->has($courier->courier_id),
            'finishing' => $courier->state === FleetCourierState::BLOCKED && $courier->courier?->blocked_at === null && Fleet::finishing($courier->courier_id),
            'unpaid' => $owed === null ? null : ($owed[$courier->courier_id] ?? Money::zero())->toString(),
            'created_at' => $courier->created_at?->toIso8601String(),
        ])->all());
    }

    /** What others are paid is for who sees the finances, or pays it. */
    private function seesPay(Request $request): bool
    {
        $member = $this->member($request);

        return $this->permissions->has($member, AdminPermission::FINANCE_VIEW) || $this->permissions->has($member, AdminPermission::PAYOUTS_APPROVE);
    }

    private function missing(): JsonResponse
    {
        return $this->refuse('Kuryer topilmadi.', 'not_found', 404);
    }
}
