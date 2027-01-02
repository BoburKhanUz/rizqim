<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Consent\ConsentButton;
use App\Domain\Agents\Consent\ConsentText;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\People\AgentOffice;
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
        // (Of another place, and of another phone than the presser's)
        $unasked = $this->draft($this->makeAgent());
        $mine = ConsentButton::under($this->place, self::OWNER)[0][0]['callback_data'];
        $of = ConsentButton::under($this->place, '+998935550044')[0][0]['callback_data'];
        foreach ([[$this->place, '7400', null], [$this->place, (string) $this->agent->telegram_id, null], [$this->place, self::CHAT, str_replace($this->place->uuid, $unasked->uuid, $mine)], [$this->place, self::CHAT, $of], [$this->place, self::CHAT, "agd:{$this->place->uuid}"], [$this->place, self::CHAT, 'agd:x'], [$this->place, self::CHAT, 'agd:0190a3b0-0000-7000-8000-0000000000aa']] as [$place, $from, $data]) {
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
        $this->assertSame([StoreApplicationStage::REJECTED, '+99893*****11'], [$application->refresh()->stage, $application->phone]);
    }

    /** Who said no is known by the message they had, not by what the agent has made of the place since */
    public function test_the_agent_cannot_make_the_no_unheard(): void
    {
        $changed = fn (AgentPlace $place, ?string $phone) => $this->agentJson($place->agent, 'PUT', "places/{$place->uuid}", ['version' => $place->version, 'owner_phone' => $phone])->assertOk();
        $givenUp = fn (AgentPlace $place) => $this->agentJson($place->agent, 'POST', "places/{$place->uuid}/give-up", ['reason' => 'Ketdim'])->assertOk();
        $ways = [
            'another phone' => [fn (AgentPlace $place) => $changed($place, '+998935550012'), 'draft'],
            'no phone' => [fn (AgentPlace $place) => $changed($place, null), 'draft'],
            'given up' => [$givenUp, 'released'],
            'forgotten' => [fn (AgentPlace $place) => $place->forceFill(['released_at' => now(), 'release_reason' => 'given_up', 'owner_phone' => null, 'owner_name' => null])->save(), 'released'],
        ];
        foreach ($ways as $way => [$do, $step]) {
            $place = $this->draft($this->makeAgent(name: "Agent {$way}"))->refresh();
            $this->ask($place)->assertOk();
            $do($place);
            $this->pressNotMe($place, self::CHAT)->assertOk();
            $this->assertSame(ConsentText::DENIED, $this->answered(), $way);
            $this->assertSame($step, $place->refresh()->step()->value, $way);
            $this->assertSame(1, $place->events()->where('kind', 'denied')->count(), $way);
            $task = StoreTask::query()->latest('id')->firstOrFail();
            $this->assertStringContainsString("Agent {$way}", $task->title);
            $this->assertSame([StoreApplicationStage::REJECTED, '+99893*****11'], [$task->application->stage, $task->application->phone], $way);
            // Once, and nobody writes there for a while: not this agent, not another
            $this->pressNotMe($place, self::CHAT);
            $this->assertSame(ConsentText::STALE, $this->answered(), $way);
            $this->travel(2)->days();
            $this->ask($this->draft($this->makeAgent()))->assertStatus(429);
            $this->assertStringNotContainsString(substr(self::OWNER, -7), (string) json_encode(AgentPlaceEvent::query()->get()->toArray()));
            $this->travel(40)->days();
        }
        $this->assertSame(count($ways), StoreTask::query()->count());
    }

    /** The one to talk to is who wrote to a stranger, not who has got the place since */
    public function test_the_task_names_the_agent_who_wrote(): void
    {
        $this->ask()->assertOk();
        $button = ConsentButton::under($this->place, self::OWNER)[0][0]['callback_data'];
        $this->assertLessThanOrEqual(64, strlen($button));
        foreach (['Ikkinchi Agent', 'Uchinchi Agent'] as $name) {
            app(AgentOffice::class)->movePlaces($this->place->refresh()->agent_id, $this->makeAgent(name: $name)->id, null, $this->office);
        }
        $this->pressNotMe($this->place, self::CHAT, $button);
        $this->assertSame(ConsentText::DENIED, $this->answered());
        $title = StoreTask::query()->sole()->title;
        $this->assertStringContainsString('agent Sardor Agent', $title);
        $this->assertStringNotContainsString('Uchinchi', $title);
        $this->assertSame($this->agent->id, $this->place->events()->where('kind', 'denied')->sole()->agent_id);
        $this->assertSame('released', $this->place->refresh()->step()->value);
    }

    public function test_the_phone_put_back_is_the_phone_that_said_no(): void
    {
        $this->ask()->assertOk();
        $this->place->update(['owner_phone' => '+998935550012']);
        $this->pressNotMe($this->place, self::CHAT);
        $this->place->update(['owner_phone' => self::OWNER]);
        $this->travel(2)->days();
        $this->ask()->assertStatus(429);
        $this->assertSame('draft', $this->place->refresh()->step()->value);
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
