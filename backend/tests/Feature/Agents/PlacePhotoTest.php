<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** Plan 6, no. 22: the pictures of a place are drawn again, kept privately and shown to who holds the place. */
class PlacePhotoTest extends TestCase
{
    use AgentFixtures;
    use RefreshDatabase;

    private Agent $agent;

    private AgentPlace $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        Storage::fake(AgentPlace::PHOTO_DISK);
        $this->agent = $this->makeAgent();
        $this->place = $this->makePlace($this->agent);
    }

    private function upload(string $bytes, string $kind = 'outside', ?Agent $agent = null, string $name = 'joy.jpg'): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->post("/api/v1/agents/places/{$this->place->uuid}/photo", ['kind' => $kind, 'photo' => UploadedFile::fake()->createWithContent($name, $bytes)], ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->agentToken($agent ?? $this->agent)]);
    }

    /** A JPEG with notes of the phone in it: an EXIF block that holds where it was taken */
    private function jpeg(int $width = 60, int $height = 40): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $notes = "Exif\0\0GPS 41.2756 69.2034";

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($notes) + 2) . $notes . substr($jpeg, 2);
    }

    /** @return list<string> */
    private function files(): array
    {
        return Storage::disk(AgentPlace::PHOTO_DISK)->allFiles();
    }

    public function test_the_picture_is_kept_without_the_phones_notes_and_replaced_by_the_next(): void
    {
        $answer = $this->upload($this->jpeg());
        AgentContract::assertAnswers('agents.photo', $answer);
        $answer->assertJsonPath('data.version', 1);
        $this->assertNotNull($answer->json('data.photo_at'));
        $first = $this->files();
        $this->assertCount(1, $first);
        $shown = $this->agentJson($this->agent, 'GET', "places/{$this->place->uuid}/photo/outside")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', (string) $shown->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $shown->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('GPS', (string) $shown->getContent());
        $this->assertSame([60, 40], array_slice((array) getimagesizefromstring((string) $shown->getContent()), 0, 2));

        $this->upload($this->jpeg(50, 50))->assertOk();
        $this->assertCount(1, $this->files());
        $this->assertNotSame($first, $this->files());
        $this->agentJson($this->agent, 'GET', "places/{$this->place->uuid}/photo/stand")->assertStatus(404);
    }

    public function test_what_is_no_picture_is_refused(): void
    {
        $broken = substr($this->jpeg(), 0, 60);
        AgentContract::assertAnswers('agents.photo.422.picture_unreadable', $this->upload($broken));
        $this->upload('<?php echo 1;', name: 'joy.php')->assertStatus(422);
        $this->assertSame([], $this->files());
    }

    public function test_each_picture_has_its_time_and_its_holder(): void
    {
        $this->upload($this->jpeg(), 'stand')->assertStatus(409)->assertJsonPath('data.reason', 'not_approved');
        $this->upload($this->jpeg(), agent: $this->makeAgent())->assertStatus(404);
        $application = $this->makeApplication(StoreApplicationStage::REVIEW);
        $this->place->update(['application_id' => $application->id, 'consent_at' => now(), 'submitted_at' => now()]);
        $this->upload($this->jpeg())->assertStatus(409)->assertJsonPath('data.reason', 'not_editable');
        $this->assertSame([], $this->files());
        $application->update(['stage' => StoreApplicationStage::TRAINING]);
        $this->upload($this->jpeg(), 'stand')->assertOk();
        $this->upload($this->jpeg())->assertStatus(409);
        $this->assertCount(1, $this->files());
        $this->agentJson($this->makeAgent(), 'GET', "places/{$this->place->uuid}/photo/stand")->assertStatus(404);
    }
}
