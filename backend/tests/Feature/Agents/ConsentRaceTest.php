<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Consent\OwnerConsent;
use App\Domain\Agents\Enums\AgentConsentChannel;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\People\AgentOffice;
use App\Domain\Agents\Places\PlaceDraft;
use App\Domain\Agents\Places\PlaceSteps;
use App\Models\StoreApplication;
use App\Models\User;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Stores\StoreAdminException;
use App\Services\Auth\PhoneOtpService;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Cache\RateLimiter as Limiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Fleet\FleetRaces;
use Tests\Feature\PosBooking\FakeSmsService;
use Tests\TestCase;

/** Plan 6, no. 7, and the draft: two agents, or two phones of one, at the same moment, each on a connection of its own. */
class ConsentRaceTest extends TestCase
{
    use AgentFixtures;
    use FleetRaces;

    private string $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces(fn () => $this->setUpAgents());
        $this->phone = '+99893' . random_int(1_000_000, 9_999_999);
        config(['agents.limits.consent' => ['phone' => ['minute' => 2, 'hour' => 3, 'day' => 3, 'month' => 9], 'agent' => ['hour' => 9, 'day' => 9], 'place' => 9, 'tries' => ['agent' => 9, 'place' => 9], 'resend_seconds' => 1, 'denied_days' => 2]]);
    }

    protected function tearDown(): void
    {
        if (isset($this->office)) {
            $people = [...Agent::query()->pluck('user_id')->all(), $this->office->id];
            $applications = StoreApplication::query()->where('region_id', $this->region->id)->pluck('id');
            foreach (['agent_place_events', 'agent_places', 'agents'] as $table) {
                DB::table($table)->delete();
            }
            StoreApplication::query()->whereKey($applications)->delete();
            $this->withoutAuditLogGuard(fn () => DB::table('audit_logs')->whereIn('user_id', $people)->orWhere('action', 'like', 'agents.%')->delete());
            DB::table('phone_verifications')->where('phone', $this->phone)->delete();
            User::query()->whereKey($people)->get()->each->forceDelete();
            $this->district->delete();
            $this->region->delete();
        }
        $this->tearDownRaces();
        parent::tearDown();
    }

    private function draft(): AgentPlace
    {
        return $this->makePlace($this->makeAgent(), ['owner_phone' => $this->phone, 'consent_asked_at' => now(), 'district_id' => $this->district->id]);
    }

    /** Both have a code of the owner and type it at once: one of them has the restaurant, the other is told so. */
    public function test_two_verified_codes_of_one_owner(): void
    {
        foreach (range(1, 3) as $round) {
            $places = [$this->draft(), $this->draft()];
            $codes = array_map(function (AgentPlace $place) {
                app(PhoneOtpService::class)->keep($this->phone, $code = PhoneOtpService::newCode(), $place->consentPurpose());

                return $code;
            }, $places);
            $at = microtime(true) + 0.7;
            $results = $this->race(2, function (int $i) use ($places, $codes, $at) {
                time_sleep_until(max($at, microtime(true) + 0.001));
                try {
                    return app(OwnerConsent::class)->give($places[$i]->agent, $places[$i], $codes[$i])->step()->value;
                } catch (AgentRefusal $e) {
                    return $e->reason->value;
                }
            }, fn () => null, 0);
            sort($results);
            $this->assertSame(['agreed', 'phone_reserved'], $results, "round {$round}");
            $this->assertSame(1, AgentPlace::query()->where('owner_phone', $this->phone)->whereNotNull('consent_at')->count());
            // The refused one left nothing behind
            $this->assertSame(1, StoreApplication::query()->where('phone', $this->phone)->count());
            StoreApplication::query()->where('phone', $this->phone)->update(['phone' => '+998930000000']);
            AgentPlace::query()->where('owner_phone', $this->phone)->update(['owner_phone' => null]);
        }
    }

    /** Two agents ask one phone at the same moment: one message goes. */
    public function test_two_messages_to_one_phone(): void
    {
        $places = [$this->draft(), $this->draft()];
        $this->app->instance(SmsServiceInterface::class, new FakeSmsService());
        // A count both processes see, as in Redis
        config(['agents.limits.consent.resend_seconds' => 40, 'cache.limiter' => 'database']);
        $this->app->forgetInstance(Limiter::class);
        RateLimiter::clearResolvedInstances();
        $at = microtime(true) + 0.7;
        $results = $this->race(2, function (int $i) use ($places, $at) {
            time_sleep_until(max($at, microtime(true) + 0.001));
            try {
                app(OwnerConsent::class)->send($places[$i]->agent, $places[$i], AgentConsentChannel::AUTO);

                return 'sent';
            } catch (AgentRefusal $e) {
                return $e->reason->value;
            }
        }, fn () => null, 0);
        sort($results);
        DB::table('cache')->where('key', 'like', '%agents:consent:%')->delete();
        $this->assertSame(['sent', 'too_many_codes'], $results);
    }

    /** One new place sent twice side by side is one place; the last one the day allows is not two. */
    public function test_a_new_place_sent_twice_at_once(): void
    {
        $agent = $this->makeAgent();
        $save = function (string $uuid, string $name) use ($agent): string {
            try {
                return 'v' . app(PlaceDraft::class)->save($agent, $uuid, ['name' => $name, 'kind' => 'cafe'])->version;
            } catch (AgentRefusal $e) {
                return $e->reason->value;
            }
        };
        $held = fn () => Agents::rows(fn () => Agent::query()->whereKey($agent->id)->lockForUpdate()->first());
        $uuid = (string) Str::uuid();
        $this->assertSame(['v1', 'v1'], $this->race(2, fn () => $save($uuid, 'Joy'), $held));
        $this->assertSame([1, 1], [AgentPlace::query()->where('agent_id', $agent->id)->count(), $agent->places()->sole()->events()->count()]);

        config(['agents.limits.places_per_day' => 2]);
        $results = $this->race(2, fn (int $i) => $save((string) Str::uuid(), "Joy {$i}"), $held);
        sort($results);
        $this->assertSame(['too_many_places', 'v1'], $results);
    }

    /** Two phones of one agent change the same version: one change is kept, the other is told. */
    public function test_two_changes_over_one_version(): void
    {
        $place = $this->draft();
        $results = $this->race(2, function (int $i) use ($place) {
            try {
                return 'v' . app(PlaceDraft::class)->save($place->agent, $place->uuid, ['version' => 1, 'address' => "Manzil {$i}"])->version;
            } catch (AgentRefusal $e) {
                return $e->reason->value;
            }
        }, fn () => AgentPlace::query()->whereKey($place->id)->lockForUpdate()->first());
        sort($results);
        $this->assertSame(['v2', 'version_changed'], $results);
    }

    /**
     * The office gives an application, or moves the places, while the agent is at work: neither stops the other, for an agent's row is
     * never locked so that an event of theirs (its foreign key) would wait for it.
     */
    public function test_the_office_and_the_agent_at_work_do_not_lock_each_other_out(): void
    {
        $agent = $this->makeAgent();
        $to = $this->makeAgent();
        $lead = $this->makePlace($agent, ['application_id' => $this->makeApplication(source: 'website')->id]);
        // First the agent waits for the row held here, then the office has the agent's and waits behind them
        $race = fn (AgentPlace|StoreApplication $held, \Closure $act, \Closure $office) => $this->race(2, function (int $i) use ($act, $office) {
            usleep($i * 250_000);
            try {
                return (string) ($i === 0 ? $act() : $office());
            } catch (AgentRefusal $e) {
                return $e->reason->value;
            }
        }, fn () => $held->newQuery()->whereKey($held->id)->lockForUpdate()->first());

        $this->assertSame(['lead', 'has_agent'], $race(
            $lead->application,
            fn () => app(PlaceSteps::class)->contacted($agent, $lead)->step()->value,
            fn () => app(AgentOffice::class)->giveApplication($lead->application->uuid, $agent->id, $this->office)['name'],
        ));
        $this->assertSame(['lead', '1'], $race(
            $lead,
            fn () => app(PlaceSteps::class)->posWanted($agent, $lead)->step()->value,
            fn () => app(AgentOffice::class)->movePlaces($agent->id, $to->id, null, $this->office),
        ));
        $this->assertSame(['contacted', 'pos_wanted', 'moved'], $lead->events()->pluck('kind')->map->value->all());
        $this->assertSame($to->id, $lead->refresh()->agent_id);
    }

    /** An owner whose reservation with the same agent is over agrees again while the office moves both places. */
    public function test_two_places_of_one_owner_are_locked_in_the_order_the_office_takes_them(): void
    {
        $agent = $this->makeAgent();
        $to = $this->makeAgent();
        $with = ['owner_phone' => $this->phone, 'consent_asked_at' => now(), 'district_id' => $this->district->id];
        $old = $this->makePlace($agent, [...$with, 'consent_at' => now()->subDay(), 'reserved_until' => now()->subMinute()]);
        $new = $this->makePlace($agent, $with);
        app(PhoneOtpService::class)->keep($this->phone, $code = PhoneOtpService::newCode(), $new->consentPurpose());
        $results = $this->race(2, function (int $i) use ($agent, $to, $new, $code) {
            usleep($i * 300_000);

            return $i === 0 ? app(OwnerConsent::class)->give($agent, $new, $code)->step()->value : (string) app(AgentOffice::class)->movePlaces($agent->id, $to->id, null, $this->office);
        }, fn () => AgentPlace::query()->whereKey($new->id)->lockForUpdate()->first(), 900_000);
        $this->assertSame(['agreed', '1'], $results);
        $this->assertSame(['expired', $to->id], [$old->refresh()->release_reason->value, $new->refresh()->agent_id]);
    }

    /** The office gives the site's application to one agent while its owner agrees with another: one of the two has it. */
    public function test_an_application_of_the_site_given_and_taken_at_once(): void
    {
        foreach ([0, 1] as $first) {
            $left = $this->makeApplication(source: 'website');
            $left->update(['phone' => $this->phone]);
            $place = $this->draft();
            $other = $this->makeAgent();
            app(PhoneOtpService::class)->keep($this->phone, $code = PhoneOtpService::newCode(), $place->consentPurpose());
            $results = $this->race(2, function (int $i) use ($first, $left, $place, $other, $code) {
                usleep($i === $first ? 0 : 250_000);
                try {
                    return $i === 0 ? app(OwnerConsent::class)->give($place->agent, $place, $code)->step()->value : app(AgentOffice::class)->giveApplication($left->uuid, $other->id, $this->office)['step'];
                } catch (AgentRefusal $e) {
                    return $e->reason->value;
                }
            }, fn () => StoreApplication::query()->whereKey($left->id)->lockForUpdate()->first());
            $this->assertSame($first === 0 ? ['agreed', 'has_agent'] : ['phone_reserved', 'lead'], $results);
            $this->assertSame(1, StoreApplication::query()->where('phone', $this->phone)->count());
            $this->assertSame($first === 0 ? $place->agent_id : $other->id, AgentPlace::query()->where('application_id', $left->id)->sole()->agent_id);
            $left->refresh()->update(['phone' => '+998930000000']);
            AgentPlace::query()->where('owner_phone', $this->phone)->update(['owner_phone' => null]);
        }
    }

    /** The office refuses an application of the site in the moment it becomes an agent's: no place is left behind with its owner's phone. */
    public function test_an_application_refused_while_its_owner_agrees(): void
    {
        $left = $this->makeApplication(source: 'website');
        $left->update(['phone' => $this->phone]);
        $place = $this->draft();
        app(PhoneOtpService::class)->keep($this->phone, $code = PhoneOtpService::newCode(), $place->consentPurpose());
        $results = $this->race(2, function (int $i) use ($left, $place, $code) {
            usleep($i * 250_000);
            try {
                return $i === 0 ? app(OwnerConsent::class)->give($place->agent, $place, $code)->step()->value : app(ApplicationPipeline::class)->reject($left, $this->office, 'Sinov')->stage->value;
            } catch (StoreAdminException $e) {
                return $e->reason;
            }
        }, fn () => StoreApplication::query()->whereKey($left->id)->lockForUpdate()->first());
        $this->assertSame(['agreed', 'agent_came'], $results);
        $this->assertSame('agreed', $place->refresh()->step()->value);
        app(ApplicationPipeline::class)->reject($left, $this->office, 'Sinov');
        $this->assertSame('rejected', $place->refresh()->release_reason->value);
    }
}
