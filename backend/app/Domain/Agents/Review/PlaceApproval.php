<?php

namespace App\Domain\Agents\Review;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\MenuPhoto\MenuImports;
use App\Enums\StoreApplicationStage;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Branch;
use App\Models\District;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\System\FeatureFlagAdmin;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Stores\StoreActions;
use App\Services\Admin\Stores\StoreAdminException;
use App\Services\Catalog\ProductWriter;
use App\Services\Auth\StaffAccountService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The office's two answers to a place an agent has sent: the restaurant is made out of the draft, all of it in one transaction
 * and still hidden, or the place goes back to the agent with a reason. Who locks what, always in this order: the place, its
 * application, its store.
 */
class PlaceApproval
{
    /** What the office has settled by approving: the lists of the stages the application passes */
    private const TICKS = ['contacted', 'tin_checked', 'legal_name', 'menu_entered', 'prices', 'working_hours'];

    public function __construct(
        private readonly ApplicationPipeline $pipeline,
        private readonly StoreActions $stores,
        private readonly ProductWriter $products,
        private readonly StaffAccountService $staff,
        private readonly FeatureFlagAdmin $flags,
        private readonly AgentMessages $messages,
    ) {}

    /**
     * @param  array{version: int, called: bool, tin: string, legal_name: string, owner_is_employee?: bool|null, name?: string|null, address?: string|null, district_id?: int|null}  $data
     * @return array{place: AgentPlace, store: Store, link_sent: bool} link_sent: the owner has their link by SMS; it is shown to nobody
     *
     * @throws AgentRefusal
     * @throws StoreAdminException
     */
    public function approve(string $uuid, array $data, User $member): array
    {
        if (!$data['called']) {
            throw new AgentRefusal(AgentReason::NOT_CALLED);
        }
        $tin = (string) preg_replace('/\s+/', '', $data['tin']);
        if (preg_match('/^\d{9}$/', $tin) !== 1) {
            throw new AgentRefusal(AgentReason::TIN_INVALID);
        }

        try {
            [$place, $store] = Agents::rows(fn () => DB::transaction(function () use ($uuid, $data, $tin, $member) {
                $place = self::lock($uuid);
                // What the office has looked at, and nothing written since
                if ($place->version !== $data['version']) {
                    throw new AgentRefusal(AgentReason::VERSION_CHANGED);
                }
                $place->fill(['tin' => $tin, ...array_filter(array_intersect_key($data, ['name' => 1, 'address' => 1, 'district_id' => 1]), filled(...))]);
                if ($place->lat === null || $place->district_id === null || blank($place->address) || ($place->menu ?? []) === [] || $place->work === null
                    // Sent before the app asked for it: an empty fee is not a free delivery
                    || ($place->work['delivery'] && $place->work['delivery_fee'] === null)
                    // Somebody who has deleted their account since is no longer written here (AccountEraser)
                    || $place->owner_phone === null || (!$place->work['staff']['self'] && self::staffPhone($place) === null)) {
                    throw new AgentRefusal(AgentReason::INCOMPLETE);
                }
                // The app says it before; somebody may have become an agent since
                if (Agent::hasPhone($place->owner_phone, self::staffPhone($place))) {
                    throw new AgentRefusal(AgentReason::AGENT_PHONE);
                }
                $twin = PlaceDuplicates::certain($place);
                if ($twin !== null) {
                    throw self::duplicate($twin);
                }
                $place->save();

                return [$place, $this->open($place, (string) $data['legal_name'], (bool) ($data['owner_is_employee'] ?? false), $member)];
            }));
        } catch (StoreAdminException $e) {
            throw match ($e->reason) {
                'owner_phone_taken' => new AgentRefusal(AgentReason::OWNER_PHONE_TAKEN),
                'owner_phone_employee' => new AgentRefusal(AgentReason::OWNER_PHONE_EMPLOYEE),
                // The office has made the restaurant out of the application by hand
                'already_converted' => self::duplicate(Store::query()->find($e->data['store_id'])),
                default => $e,
            };
        }

        return ['place' => $place, 'store' => $store, 'link_sent' => $this->sendLink($store)];
    }

    /**
     * @throws AgentRefusal
     * @throws StoreAdminException
     */
    public function giveBack(string $uuid, string $reason, User $member): AgentPlace
    {
        return Agents::rows(fn () => DB::transaction(function () use ($uuid, $reason, $member) {
            $place = self::lock($uuid);
            // The days it lay with the office are not the agent's
            $place->forceFill([
                'returned_at' => now(),
                'return_reason' => trim($reason),
                'reserved_until' => $place->reserved_until?->addSeconds((int) $place->submitted_at->diffInSeconds(now())),
            ])->save();
            $place->setRelation('application', $this->pipeline->move($place->application, StoreApplicationStage::APPLICATION, $member, trim($reason), returned: true));
            $place->record(AgentPlaceEventKind::RETURNED, $member);
            $this->messages->returned($place);

            return $place;
        }));
    }

    /** The hidden restaurant, its menu and its people, and the application as far as the agent's part: the opening. */
    private function open(AgentPlace $place, string $legalName, bool $ownerIsEmployee, User $member): Store
    {
        $application = $place->application;
        $this->pipeline->update($application, ['name' => $place->name, 'tin' => $place->tin]);
        $work = $place->work;
        /** @var District $district */
        $district = District::query()->findOrFail($place->district_id);

        ['store' => $store] = $this->pipeline->convert($application, [
            'legal_name' => $legalName,
            'owner_name' => $place->owner_name,
            'owner_phone' => $place->owner_phone,
            'owner_is_employee' => $ownerIsEmployee,
            // No bank account yet: the owner turns the others on in the panel, as any owner does
            'payment_methods' => ['cash'],
            'branch_region_id' => $district->region_id,
            'branch_district_id' => $district->id,
            'branch_address' => $place->address,
            'branch_lat' => $place->lat,
            'branch_lng' => $place->lng,
            'branch_open_time' => $work['open'],
            'branch_close_time' => $work['close'],
        ]);
        $store->update(['payment_settings' => [
            ...$store->payment_settings ?? [],
            'delivery_enabled' => $work['delivery'],
            'pickup_enabled' => $work['pickup'],
            'delivery_fee' => $work['delivery'] ? Money::of($work['delivery_fee'])->toFloat() : 0,
        ]]);

        foreach ($place->menu as $dish) {
            $this->products->create((int) $store->id, ['name' => $dish['name'], 'category_id' => $dish['category_id'], 'is_active' => true], [['name' => MenuImports::ONLY_VARIANT, 'price' => $dish['price']]]);
        }
        if (!$work['staff']['self']) {
            $this->staff->create((int) $store->id, [
                'name' => $work['staff']['name'],
                'role' => UserRole::MANAGER->value,
                'branch_id' => (int) Branch::query()->where('store_id', $store->id)->sole()->id,
                'phone' => self::staffPhone($place),
            ], null, sendInvite: false);
            // The account has them now, and its holder can have them erased there
            $place->update(['work' => $place->workWithoutStaff()]);
        }
        $this->flags->set($store, Features::PARTNER_APP, true);
        if ($work['delivery']) {
            $this->flags->set($store, Features::SELF_DELIVERY, true);
        }

        foreach (self::TICKS as $item) {
            $application = $this->pipeline->tick($application, $item, true, $member);
        }
        $place->setRelation('application', $this->pipeline->move($application, StoreApplicationStage::TRAINING, $member, 'Agent olib kelgan joy tasdiqlandi'));
        $place->record(AgentPlaceEventKind::APPROVED, $member);
        $this->messages->approved($place);

        return $store;
    }

    /** The owner's own link, by SMS alone: not in an answer, not to the agent. The restaurant is there whatever becomes of it. */
    private function sendLink(Store $store): bool
    {
        try {
            return $this->stores->regenerateTelegramLink($store)['delivered_via'] !== null;
        } catch (StoreAdminException) {
            return false;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * @throws AgentRefusal not_found, not_in_review
     */
    private static function lock(string $uuid): AgentPlace
    {
        $place = AgentPlace::query()->where('uuid', strtolower($uuid))->lockForUpdate()->first() ?? throw AgentRefusal::notFound();

        return $place->step() === AgentPlaceStep::IN_REVIEW ? $place : throw new AgentRefusal(AgentReason::NOT_IN_REVIEW);
    }

    /** Who takes the orders, if it is not the owner */
    private static function staffPhone(AgentPlace $place): ?string
    {
        $staff = $place->work['staff'];

        return $staff['self'] ? null : ApplicationPipeline::normalizePhone((string) $staff['phone']);
    }

    private static function duplicate(?Store $store): AgentRefusal
    {
        return new AgentRefusal(AgentReason::DUPLICATE, ['store' => $store !== null ? ['id' => (int) $store->id, 'name' => (string) $store->name] : null]);
    }
}
