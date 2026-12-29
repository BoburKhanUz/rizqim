<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Tracking\Gps;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 6, 7.3): the store's courier settings, read and changed by the staff.
 */
class StoreCourierSettings
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Every field in the order of CourierSettings::FIELDS; money as decimal strings. A store whose couriers are tracked is told
     * so beside them.
     *
     * @return array<string, mixed>
     */
    public function read(int $storeId): array
    {
        return $this->shape(CourierSettings::forStore($storeId)) + $this->tracked($storeId);
    }

    /**
     * @param  array<string, mixed>  $changes  validated, any subset of the fields
     * @return array<string, mixed>
     */
    public function change(User $staff, array $changes): array
    {
        $storeId = (int) $staff->store_id;

        return DB::transaction(function () use ($staff, $storeId, $changes) {
            // The store's row, not the settings': two first saves have no settings row to wait on. NO KEY: an order being
            // placed (its foreign key to the store) does not wait for it
            $store = Store::query()->whereKey($storeId)->lock('for no key update')->firstOrFail();
            $settings = CourierSettings::forStore($storeId);
            $before = $this->shape($settings);
            $settings->fill(array_intersect_key($changes, array_flip(CourierSettings::FIELDS)));
            if ($settings->isDirty()) {
                $settings->save();
            }
            $after = $this->shape($settings);
            if ($after !== $before) {
                $this->audit->record('courier.settings_updated', $store, $before, $after, [], ['actor' => $staff]);
            }

            return $after + $this->tracked($storeId);
        });
    }

    /** @return array{courier_gps?: true} */
    private function tracked(int $storeId): array
    {
        return Gps::enabledFor($storeId) ? ['courier_gps' => true] : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(CourierSettings $settings): array
    {
        return array_combine(CourierSettings::FIELDS, array_map(function (string $field) use ($settings) {
            $value = $settings->getAttribute($field);

            return $value instanceof \BackedEnum ? $value->value : $value;
        }, CourierSettings::FIELDS));
    }
}
