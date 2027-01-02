<?php

namespace App\Domain\Agents\Opening;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentCheck;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Models\User;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Stores\StoreAdminException;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** The last of a place: the agent's own tick, and the opening once all four checks are true. */
class PlaceOpening
{
    public function __construct(
        private readonly ApplicationPipeline $pipeline,
        private readonly OpeningTest $test,
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AgentRefusal not_approved, already_open
     */
    public function trained(AgentPlace $place, bool $trained): AgentPlace
    {
        return Agents::rows(fn () => DB::transaction(function () use ($place, $trained) {
            $place = AgentPlace::query()->whereKey($place->id)->lockForUpdate()->firstOrFail();
            OpeningTest::approved($place);
            $place->forceFill(['staff_trained_at' => $trained ? $place->staff_trained_at ?? now() : null])->save();

            return $place;
        }));
    }

    /**
     * From here on customers see the restaurant.
     *
     * @throws AgentRefusal not_approved, already_open, checks_missing
     */
    public function open(AgentPlace $place, User $agent): void
    {
        Agents::rows(function () use ($place, $agent) {
            $storeId = OpeningTest::approved($place);
            // The first real order is not met by the test one
            $this->test->settle($place->id);

            try {
                $this->tenant->runAs($storeId, fn () => DB::transaction(function () use ($place, $agent, $storeId) {
                    $place = AgentPlace::query()->whereKey($place->id)->lockForUpdate()->firstOrFail();
                    StoreApplication::query()->whereKey($place->application_id)->lockForUpdate()->first();
                    Store::query()->whereKey($storeId)->lockForUpdate()->first();
                    OpeningTest::approved($place);
                    $missing = self::missing(OpeningChecks::of($place));
                    if ($missing !== []) {
                        throw new AgentRefusal(AgentReason::CHECKS_MISSING, ['missing' => $missing]);
                    }

                    $application = $place->application;
                    foreach (['staff_trained', 'owner_confirmed'] as $item) {
                        $application = $this->pipeline->tick($application, $item, true, $agent);
                    }
                    $this->pipeline->move($application, StoreApplicationStage::ACTIVE, $agent, 'RIZQIM agenti ochdi');
                    $place->record(AgentPlaceEventKind::OPENED, $agent);
                    $this->audit->record('agents.place_opened', $application, context: ['actor' => $agent, 'store_id' => $storeId]);
                }));
            } catch (StoreAdminException $e) {
                // The office has moved the application by hand and not done its part of the lists
                report($e);

                throw new AgentRefusal(AgentReason::NOT_APPROVED);
            }
        });
    }

    /**
     * @param  array{staff_trained: array{done: bool}, alarm: array{done: bool}, stand: array{done: bool}, test_order: array{passed_at: string|null}}  $checks
     * @return list<array{key: string, label: string}>
     */
    private static function missing(array $checks): array
    {
        $done = [
            AgentCheck::STAFF_TRAINED->value => $checks['staff_trained']['done'], AgentCheck::ALARM->value => $checks['alarm']['done'],
            AgentCheck::STAND->value => $checks['stand']['done'], AgentCheck::TEST_ORDER->value => $checks['test_order']['passed_at'] !== null,
        ];
        $missing = array_filter(AgentCheck::cases(), fn (AgentCheck $check) => !$done[$check->value]);

        return array_values(array_map(fn (AgentCheck $check) => ['key' => $check->value, 'label' => $check->label()], $missing));
    }
}
