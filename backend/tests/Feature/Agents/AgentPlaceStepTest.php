<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage as Stage;
use App\Models\StoreApplication;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The step of a place is computed, in PHP and in SQL alike; the tables refuse what the code must never write. */
class AgentPlaceStepTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
    }

    /** @return array<string, array{AgentPlaceStep, Stage|null, string, list<string>}> */
    public static function places(): array
    {
        $agent = StoreApplication::SOURCE_AGENT;

        return [
            'nothing yet' => [AgentPlaceStep::DRAFT, null, $agent, []],
            'the owner agreed' => [AgentPlaceStep::AGREED, Stage::APPLICATION, $agent, ['consent_at']],
            'the consent was taken back with the phone' => [AgentPlaceStep::DRAFT, Stage::APPLICATION, $agent, []],
            'an application of the site' => [AgentPlaceStep::LEAD, Stage::APPLICATION, 'website', []],
            'the office looks at a lead by itself' => [AgentPlaceStep::LEAD, Stage::REVIEW, 'website', []],
            'a lead whose owner agreed' => [AgentPlaceStep::AGREED, Stage::APPLICATION, 'website', ['consent_at']],
            'sent' => [AgentPlaceStep::IN_REVIEW, Stage::REVIEW, $agent, ['consent_at', 'submitted_at']],
            'sent again' => [AgentPlaceStep::IN_REVIEW, Stage::REVIEW, $agent, ['consent_at', 'submitted_at', 'returned_at']],
            'sent back' => [AgentPlaceStep::RETURNED, Stage::APPLICATION, $agent, ['consent_at', 'submitted_at', 'returned_at']],
            'approved' => [AgentPlaceStep::APPROVED, Stage::TRAINING, $agent, ['consent_at', 'submitted_at']],
            'approved, in a stage of the office' => [AgentPlaceStep::APPROVED, Stage::DEVICES, $agent, ['consent_at', 'submitted_at', 'returned_at']],
            'open' => [AgentPlaceStep::OPEN, Stage::ACTIVE, $agent, ['consent_at', 'submitted_at']],
            'rejected by the office' => [AgentPlaceStep::RELEASED, Stage::REJECTED, $agent, ['consent_at', 'submitted_at']],
            'released' => [AgentPlaceStep::RELEASED, Stage::APPLICATION, $agent, ['consent_at', 'released_at']],
        ];
    }

    /** @param list<string> $dates */
    #[DataProvider('places')]
    public function test_the_step_is_the_same_in_php_and_in_sql(AgentPlaceStep $step, ?Stage $stage, string $source, array $dates): void
    {
        $place = $this->makePlace($agent = $this->makeAgent(), [
            'application_id' => $stage !== null ? $this->makeApplication($stage, $source)->id : null, 'owner_phone' => '+998935550011',
            ...array_fill_keys($dates, now()), ...(in_array('released_at', $dates, true) ? ['release_reason' => AgentPlaceRelease::GIVEN_UP] : []),
        ]);
        $this->assertSame($step, $place->refresh()->step());
        foreach (AgentPlaceStep::cases() as $case) {
            $this->assertSame($case === $step ? [$place->id] : [], AgentPlace::query()->inStep($case)->pluck('agent_places.id')->all(), $case->value);
        }
        $this->assertSame([$step->value => 1], AgentPlace::countsOf($agent->id));
    }

    public function test_the_model_keeps_the_name_key_and_the_history_keeps_who_held_the_place(): void
    {
        $place = $this->makePlace($first = $this->makeAgent(), ['name' => 'Лағмон (Чорсу)']);
        $this->assertSame('lagmonchorsu', $place->name_key);
        $place->record(AgentPlaceEventKind::CREATED, $first->user);
        $place->update(['agent_id' => $this->makeAgent()->id]);
        $place->record(AgentPlaceEventKind::MOVED);
        $this->assertSame([$first->id, $place->agent_id], $place->events()->pluck('agent_id')->all());
        $this->assertLessThanOrEqual(32, strlen((new AgentPlace())->forceFill(['id' => 999_999_999_999_999_999])->consentPurpose()));
    }

    /** What the database itself refuses. */
    public function test_the_tables_refuse_what_cannot_be(): void
    {
        $agent = $this->makeAgent();
        $agreed = ['owner_phone' => '+998935550011', 'consent_at' => now()];
        $held = $this->makePlace($agent, $agreed + ['application_id' => $application = $this->makeApplication()->id]);
        $refused = [
            'one owner, two consents' => fn () => $this->makePlace($this->makeAgent(), $agreed),
            'one application, two places' => fn () => $this->makePlace($agent, ['application_id' => $application]),
            'half a point' => fn () => $this->makePlace($agent, ['lat' => 41.3]),
            'sent without a consent' => fn () => $this->makePlace($agent, ['submitted_at' => now()]),
            'released without a reason' => fn () => $this->makePlace($agent, ['released_at' => now()]),
            'a menu that is no list' => fn () => $this->makePlace($agent, ['menu' => ['a' => 1]]),
            'one phone, two agents' => fn () => $this->makeAgent(['phone' => $agent->phone]),
            'one Telegram, two agents' => fn () => $this->makeAgent(['telegram_id' => $agent->telegram_id]),
            'blocked by nobody' => fn () => $this->makeAgent(['blocked_at' => now()]),
            'joined without Telegram' => fn () => $this->makeAgent(['telegram_id' => null]),
            'an event of no kind' => fn () => DB::transaction(fn () => DB::table('agent_place_events')->insert(['place_id' => $held->id, 'agent_id' => $agent->id, 'kind' => 'other', 'created_at' => now()])),
        ];
        foreach ($refused as $what => $write) {
            try {
                DB::transaction($write);
                $this->fail($what);
            } catch (QueryException $e) {
                $this->assertContains((string) $e->getCode(), ['23505', '23514'], $what . ': ' . $e->getMessage());
            }
        }
        // Free again once the first is released, and the number of an agent once they are blocked
        $held->update(['released_at' => now(), 'release_reason' => AgentPlaceRelease::DENIED]);
        $this->makePlace($this->makeAgent(), $agreed + ['application_id' => $application]);
        $agent->update(['blocked_at' => now(), 'blocked_by' => $this->office->id]);
        $this->assertNotNull($this->makeAgent(['phone' => $agent->phone])->id);
        $this->assertTrue(Str::isUuid($held->uuid));
    }
}
