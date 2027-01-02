<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Consent\ConsentText;
use App\Enums\StoreApplicationStage;
use App\Models\AuditLog;
use App\Models\StoreApplication;
use App\Models\StoreTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Plan 6, no. 5: "Bu men emasman" ends the agent's place at once, from the phone's own Telegram only. */
class ConsentButtonTest extends TestCase
{
    use OwnerConsentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpConsent();
        $this->customer(self::OWNER, self::CHAT);
    }

    public function test_the_owner_says_no(): void
    {
        $this->ask()->assertOk();
        $code = $this->botCode();
        $this->pressNotMe($this->place, self::CHAT)->assertOk();
        $this->assertSame(ConsentText::DENIED, $this->answered());
        $edited = $this->botMessages(self::CHAT, 'editMessageText');
        $this->assertSame(ConsentText::DENIED, $edited[0]['text']);

        $place = $this->place->refresh();
        $this->assertSame(['released', 'denied'], [$place->step()->value, $place->release_reason->value]);
        $this->assertSame(['denied'], $place->events()->pluck('kind')->map->value->all());
        $application = StoreApplication::query()->sole();
        $this->assertSame([StoreApplicationStage::REJECTED, StoreApplication::SOURCE_AGENT], [$application->stage, $application->source]);
        $task = StoreTask::query()->sole();
        $this->assertSame([$application->id, $this->office->id], [$task->application_id, $task->assignee_id]);
        $this->assertStringContainsString('Sardor Agent', $task->title);
        $this->assertSame(1, AuditLog::query()->where('action', 'agents.place_released')->count());

        // Its code is dead, and nobody asks this phone again for a while
        $this->tell($code)->assertStatus(409);
        $this->travel(2)->days();
        $this->ask($this->draft($this->makeAgent()))->assertStatus(429);
        // Once
        $this->pressNotMe($this->place, self::CHAT)->assertOk();
        $this->assertSame(ConsentText::STALE, $this->answered());
        $this->assertSame(1, StoreTask::query()->count());
    }

    public function test_nobody_else_can_say_it(): void
    {
        $this->ask()->assertOk();
        $this->customer('+998935550044', '7400');
        $unasked = $this->draft($this->makeAgent());
        foreach ([[$this->place, '7400', null], [$this->place, (string) $this->agent->telegram_id, null], [$unasked, self::CHAT, null], [$this->place, self::CHAT, 'agd:x'], [$this->place, self::CHAT, 'agd:0190a3b0-0000-7000-8000-0000000000aa']] as [$place, $from, $data]) {
            $this->pressNotMe($place, $from, $data)->assertOk();
            $this->assertSame(ConsentText::STALE, $this->answered());
        }
        $this->assertSame('draft', $this->place->refresh()->step()->value);
        $this->assertSame(0, StoreTask::query()->count());
    }

    public function test_after_the_consent_it_still_counts_until_the_office_has_approved(): void
    {
        $this->ask()->assertOk();
        $this->tell($this->botCode())->assertOk();
        $application = StoreApplication::query()->sole();
        $application->update(['stage' => StoreApplicationStage::TRAINING]);
        $this->place->refresh()->update(['submitted_at' => now()]);
        $this->pressNotMe($this->place, self::CHAT);
        $this->assertSame(ConsentText::STALE, $this->answered());
        $application->update(['stage' => StoreApplicationStage::REVIEW]);
        $this->pressNotMe($this->place, self::CHAT);
        $this->assertSame(ConsentText::DENIED, $this->answered());
        $this->assertSame(StoreApplicationStage::REJECTED, $application->refresh()->stage);
    }

    public function test_an_application_of_the_site_stays_open_with_the_task(): void
    {
        $lead = $this->makeApplication(source: 'website');
        $this->place->update(['application_id' => $lead->id]);
        $this->ask()->assertOk();
        $this->pressNotMe($this->place, self::CHAT);
        $this->assertSame(StoreApplicationStage::APPLICATION, $lead->refresh()->stage);
        $this->assertSame($lead->id, StoreTask::query()->sole()->application_id);
    }

    public function test_switched_off_the_button_is_unknown(): void
    {
        $this->ask()->assertOk();
        config(['agents.enabled' => false]);
        $this->pressNotMe($this->place, self::CHAT)->assertOk();
        config(['agents.enabled' => true]);
        $this->assertNull($this->place->refresh()->released_at);
    }
}
