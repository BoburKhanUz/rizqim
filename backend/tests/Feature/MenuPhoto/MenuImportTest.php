<?php

namespace Tests\Feature\MenuPhoto;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\Ai\PictureUnanswered;
use App\Domain\MenuPhoto\MenuImports;
use App\Domain\MenuPhoto\MenuPhoto;
use App\Domain\MenuPhoto\Reader\FakeMenuReader;
use App\Domain\MenuPhoto\Reader\MenuReader;
use App\Domain\Realtime\ChangeRevision;
use App\Features\Features;
use App\Jobs\ReadMenuPhoto;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\MenuImport;
use App\Models\MenuImportPhoto;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\Finance\Billing\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Feature\ManagementFixtures;
use Tests\TestCase;

/** Entering a menu from photos (docs/MENU_PHOTO.md), from the photos to the menu. The reader is the fake one throughout. */
class MenuImportTest extends TestCase
{
    use ManagementFixtures;
    use RefreshDatabase;

    private const URL = '/api/v1/owner/menu-imports';

    private Category $soups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpManagement();
        config(['menu.photo.enabled' => true, 'menu.photo.reader' => MenuPhoto::READER_FAKE]);
        Feature::for($this->store)->activate(Features::MENU_PHOTO);
        Feature::for($this->foreignStore)->activate(Features::MENU_PHOTO);
        Storage::fake('local');
        $this->soups = Category::create(['name' => "Sho'rvalar", 'slug' => 'shorvalar', 'is_active' => true]);
    }

    private function photo(int $width = 90 * 4, int $height = 120 * 4): UploadedFile
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));

        return UploadedFile::fake()->createWithContent('menyu.jpg', (string) ob_get_clean());
    }

    /**
     * @param  array<string, mixed>  $files
     * @param  array<string, string>  $headers
     */
    private function send(string $url, array $files, ?User $by = null, array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($by ?? $this->owner, 'sanctum')->post($url, $files, $headers + ['Accept' => 'application/json']);
    }

    /** An import of these photos, read already (the queue is the sync one) */
    private function import(UploadedFile ...$photos): int
    {
        return (int) $this->send(self::URL, ['photos' => $photos ?: [$this->photo()]])->assertCreated()->json('data.id');
    }

    private function get_(int $id, ?User $by = null): TestResponse
    {
        return $this->as($by ?? $this->owner, 'GET', self::URL . "/{$id}");
    }

    /** "2-1" is the first dish of the photo that is in the second place of the newest import now: its key */
    private function key(string $dish): string
    {
        [$n, $index] = explode('-', $dish);
        $photo = MenuImportPhoto::query()->where('n', $n)->whereNull('left_at')->latest('id')->first();

        return ($photo->id ?? 0) . '-' . $index;
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function item(string $dish, array $more = []): array
    {
        return $more + ['key' => $this->key($dish), 'name' => 'Mastava', 'category_id' => $this->soups->id, 'variants' => [['name' => null, 'unit' => 'piece', 'price' => 28000]]];
    }

    /** A reader that says this for every photo */
    private function reader(\Closure $read): void
    {
        $this->app->bind(MenuReader::class, fn () => new class($read) implements MenuReader
        {
            public function __construct(private readonly \Closure $read) {}

            public function read(Picture $picture, array $categories): PictureAnswer
            {
                return ($this->read)($picture, $categories);
            }
        });
    }

    // --- The switches -------------------------------------------------------------------------------------------------

    public function test_all_three_switches_must_be_on(): void
    {
        $on = fn () => $this->as($this->owner, 'GET', '/api/v1/features')->assertOk()->json('data.features.menu_photo');
        $this->assertTrue($on());
        $this->as($this->owner, 'GET', self::URL . '/open')->assertOk()->assertJsonPath('data', null);

        $off = function (string $why) use ($on): void {
            $this->assertNull($on(), $why);
            $this->as($this->owner, 'GET', self::URL . '/open')->assertForbidden()->assertJsonPath('data.reason', 'menu_photo_off');
            $this->send(self::URL, ['photos' => [$this->photo()]])->assertForbidden()->assertJsonPath('data.reason', 'menu_photo_off');
        };
        config(['menu.photo.enabled' => false]);
        $off('the server\'s switch');
        config(['menu.photo.enabled' => true, 'menu.photo.reader' => MenuPhoto::READER_CLAUDE, 'ai.api_key' => 'x', 'ai.model' => null]);
        $off('no model');
        config(['ai.model' => 'x', 'ai.api_key' => '']);
        $off('no key');
        config(['menu.photo.reader' => MenuPhoto::READER_FAKE]);
        $this->app['env'] = 'production';
        $off('the fake reader in production');
        $this->app['env'] = 'testing';
        $this->assertTrue($on());
        Feature::for($this->store)->deactivate(Features::MENU_PHOTO);
        $off('the store\'s flag');
        $this->assertSame(0, MenuImport::count());
    }

    public function test_it_is_off_out_of_the_box(): void
    {
        $ai = require config_path('ai.php');
        $this->assertSame([false, null, null], [(require config_path('menu.php'))['photo']['enabled'], $ai['api_key'], $ai['model']]);
        $this->assertFalse(Feature::for($this->makeStore('Yangi'))->active(Features::MENU_PHOTO));
    }

    public function test_only_who_manages_the_menu_and_only_their_own(): void
    {
        $id = $this->import();
        foreach ([['GET', "/{$id}"], ['GET', '/open'], ['GET', "/{$id}/photos/1"], ['DELETE', "/{$id}/photos/1"], ['POST', "/{$id}/apply"], ['DELETE', "/{$id}"]] as [$method, $url]) {
            $this->as($this->manager, $method, self::URL . $url)->assertForbidden();
            $this->as(null, $method, self::URL . $url)->assertUnauthorized();
            if ($url !== '/open') {
                $this->as($this->foreignOwner, $method, self::URL . $url, ['items' => [], 'prices' => []])->assertNotFound();
            }
        }
        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo()], $this->foreignOwner)->assertNotFound();
        $this->send(self::URL, ['photos' => [$this->photo()]], $this->manager)->assertForbidden();
        $this->as($this->foreignOwner, 'GET', self::URL . '/open')->assertOk()->assertJsonPath('data', null);
        $this->get_($id)->assertOk()->assertJsonPath('data.status', 'ready');
    }

    public function test_a_locked_subscription_reads_and_writes_nothing(): void
    {
        $id = $this->import();
        $this->partialMock(Entitlements::class, fn ($mock) => $mock->shouldReceive('settingsLocked')->andReturn(true));
        $this->get_($id)->assertOk();
        $this->send(self::URL, ['photos' => [$this->photo()]])->assertForbidden();
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", ['items' => [$this->item('1-1')], 'prices' => []])->assertForbidden();
        $this->as($this->owner, 'DELETE', self::URL . "/{$id}")->assertForbidden();
        $this->assertNull(MenuImport::sole()->closed);
    }

    // --- Photos -------------------------------------------------------------------------------------------------------

    public function test_two_photos_become_a_list(): void
    {
        $this->product->update(['name' => 'Moshxoʻrda']);
        $this->variant->update(['price' => 24000]);

        $id = $this->import($this->photo(), $this->photo(1200, 900));
        $this->assertSame(MenuImport::sole()->id, $id);

        $data = $this->get_($id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
        $this->assertSame(['id', 'status', 'created_at', 'photos', 'items', 'result'], array_keys($data));
        $this->assertSame(['ready', null], [$data['status'], $data['result']]);
        $this->assertSame([
            ['n' => 1, 'status' => 'done', 'reason' => null, 'dishes' => 12, 'width' => 360, 'height' => 480],
            ['n' => 2, 'status' => 'done', 'reason' => null, 'dishes' => 9, 'width' => 1200, 'height' => 900],
        ], $data['photos']);
        $this->assertCount(21, $data['items']);

        $this->assertSame($this->key('2-1'), $data['items'][12]['key']);
        $items = [];
        foreach ($data['items'] as $item) {
            $items[$item['photo'] . '-' . explode('-', $item['key'])[1]] = $item;
        }
        $this->assertSame(['key', 'photo', 'box', 'name', 'heading', 'category_id', 'variants', 'existing'], array_keys($items['1-1']));
        $this->assertSame([1, 'Mastava', 'BIRINCHI TAOMLAR', $this->soups->id, null],
            [$items['1-1']['photo'], $items['1-1']['name'], $items['1-1']['heading'], $items['1-1']['category_id'], $items['1-1']['existing']]);
        $this->assertEqualsWithDelta(['x' => 114 / 900, 'y' => 243 / 1200, 'w' => 665 / 900, 'h' => 50 / 1200], $items['1-1']['box'], 0.01);
        $this->assertSame([['name' => null, 'unit' => 'piece', 'price' => null, 'reason' => 'unreadable', 'options' => []]], $items['1-1']['variants']);
        $this->assertSame(['product_id' => $this->product->id, 'variant_id' => $this->variant->id, 'price' => 24000], $items['1-3']['existing']);
        $this->assertSame([24000, 38000], array_column($items['1-5']['variants'], 'price'));
        $this->assertSame([['name' => null, 'unit' => 'kg', 'price' => 190000, 'reason' => null, 'options' => []]], $items['1-7']['variants'], 'dear, and right');
        $this->assertSame([['name' => '1 six', 'unit' => 'piece', 'price' => null, 'reason' => 'corrected', 'options' => [28000, 25000]]], $items['1-10']['variants']);
        $this->assertSame([['name' => null, 'unit' => 'piece', 'price' => null, 'reason' => 'zeros', 'options' => [5000, 50000]]], $items['2-5']['variants']);

        $this->as($this->owner, 'GET', self::URL . '/open')->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(['input_tokens' => 5600, 'output_tokens' => 1500], MenuImportPhoto::firstOrFail()->usage);
    }

    /** Only the picture and the names of the categories reach the reader. */
    public function test_what_the_reader_gets(): void
    {
        $asked = [];
        $this->reader(function (Picture $picture, array $categories) use (&$asked) {
            $asked[] = [$picture->width, $picture->height, substr($picture->jpeg, 0, 2), $categories];

            return new PictureAnswer(['readable' => false, 'dishes' => []], 1, 1);
        });
        $parent = Category::create(['name' => 'Osma', 'slug' => 'osma', 'is_active' => true]);
        $leaf = Category::create(['name' => 'Kaboblar', 'slug' => 'kaboblar', 'is_active' => true, 'parent_id' => $parent->id]);
        Category::create(['name' => 'Yopiq', 'slug' => 'yopiq', 'is_active' => false]);
        $this->import();

        $this->assertCount(1, $asked);
        [$width, $height, $jpeg, $categories] = $asked[0];
        $this->assertSame([360, 480, "\xFF\xD8"], [$width, $height, $jpeg]);
        ksort($categories);
        $this->assertSame([$this->product->category_id => 'Burgers', $this->soups->id => "Sho'rvalar", $leaf->id => 'Kaboblar'], $categories);
    }

    public function test_photos_that_are_refused(): void
    {
        $bad = [
            [[], 'photos'],
            [['photos' => []], 'photos'],
            [['photos' => array_map(fn () => $this->photo(), range(1, 9))], 'photos'],
            [['photos' => ['matn']], 'photos.0'],
            [['photos' => [$this->photo(), UploadedFile::fake()->createWithContent('a.jpg', '<?php')]], 'photos.1'],
            [['photos' => [UploadedFile::fake()->create('a.jpg', 2049, 'image/jpeg')]], 'photos.0'],
            [['photos' => [$this->photo(2601, 100)]], 'photos.0'],
        ];
        foreach ($bad as [$files, $field]) {
            $this->send(self::URL, $files)->assertUnprocessable()->assertJsonValidationErrors([$field]);
        }
        $this->assertSame([0, []], [MenuImport::count(), Storage::disk('local')->allFiles()]);
    }

    public function test_failures_of_reading(): void
    {
        $id = $this->import($this->photo(FakeMenuReader::LEAST_WIDTH - 1));
        $this->get_($id)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.items', [])
            ->assertJsonPath('data.photos.0.status', 'failed')->assertJsonPath('data.photos.0.reason', 'unreadable');

        // One of two is enough to go on
        $id = $this->import($this->photo(200), $this->photo());
        $this->get_($id)->assertJsonPath('data.status', 'ready')->assertJsonCount(12, 'data.items')->assertJsonPath('data.items.0.key', $this->key('2-1'));

        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = [$message->level, $message->message, $message->context];
        });
        $this->reader(fn () => throw new PictureUnanswered('Stopped: refusal', ['input_tokens' => 9, 'output_tokens' => 1]));
        $id = $this->import();
        $this->get_($id)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.photos.0.reason', 'unavailable');
        $this->assertSame(['input_tokens' => 9, 'output_tokens' => 1], MenuImport::findOrFail($id)->photos->first()?->usage);
        $line = collect($logged)->firstWhere(1, 'Menu photo not read');
        $this->assertSame(['warning', 9, 'Stopped: refusal'], [$line[0], $line[2]['input_tokens'], $line[2]['error']]);
        $this->assertArrayNotHasKey('dishes', $line[2]);
    }

    public function test_the_picture(): void
    {
        $id = $this->import();
        $response = $this->as($this->owner, 'GET', self::URL . "/{$id}/photos/1")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([360, 480], array_slice((array) getimagesizefromstring((string) $response->getContent()), 0, 2));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $etag = (string) $response->headers->get('ETag');
        $this->withHeader('If-None-Match', $etag)->get(self::URL . "/{$id}/photos/1")->assertStatus(304);
        $this->flushHeaders();
        $this->as($this->owner, 'GET', self::URL . "/{$id}/photos/2")->assertNotFound();
        $this->as($this->owner, 'GET', self::URL . "/{$id}/photos/9")->assertNotFound();

        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo(1200, 900)])->assertOk();
        $this->withHeader('If-None-Match', $etag)->get(self::URL . "/{$id}/photos/1")->assertOk();
    }

    public function test_a_photo_is_taken_again_and_left_out(): void
    {
        $id = $this->import($this->photo(200), $this->photo());
        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo(1200, 900)])->assertOk()->assertJsonCount(2, 'data.photos')->assertJsonPath('data.photos.0.n', 1);
        $this->get_($id)->assertJsonPath('data.photos.0.dishes', 9)->assertJsonCount(21, 'data.items');
        $this->assertCount(2, Storage::disk('local')->allFiles(), 'the replaced picture is gone');

        $this->as($this->owner, 'DELETE', self::URL . "/{$id}/photos/2")->assertOk()->assertJsonCount(1, 'data.photos');
        $this->get_($id)->assertJsonCount(9, 'data.items');
        $this->as($this->owner, 'DELETE', self::URL . "/{$id}/photos/2")->assertNotFound();
        $this->as($this->owner, 'DELETE', self::URL . "/{$id}/photos/1")->assertStatus(409)->assertJsonPath('data.reason', 'menu_import_last_photo');
        $this->send(self::URL . "/{$id}/photos/2", ['photo' => $this->photo()])->assertNotFound();
        $this->send(self::URL . "/{$id}/photos/1", [])->assertUnprocessable()->assertJsonValidationErrors(['photo']);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertSame(3, MenuImportPhoto::count(), 'what was read is counted for good');
    }

    // --- Limits -------------------------------------------------------------------------------------------------------

    public function test_the_limits_of_a_day_and_of_an_import(): void
    {
        config(['menu.photo.store_per_day' => 2, 'menu.photo.platform_per_day' => 3, 'menu.photo.readings_per_import' => 3]);
        $this->travelTo('2027-01-20 18:30:00'); // 23:30 in Tashkent
        $first = $this->import();
        $id = $this->import($this->photo(), $this->photo());
        $this->assertSame('discarded', $this->get_($first)->json('data.status'), 'a new import closes the open one');
        $this->send(self::URL, ['photos' => [$this->photo()]])->assertStatus(429)->assertJsonPath('data.reason', 'menu_photo_limit');
        $this->get_($id)->assertJsonPath('data.status', 'ready');

        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo()])->assertOk();
        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo()])->assertStatus(429)->assertJsonPath('data.reason', 'menu_photo_limit');
        $this->assertCount(2, Storage::disk('local')->allFiles(), 'no picture of a refused request stays');

        // Another restaurant takes the platform's last one, and then has no more itself
        $this->send(self::URL, ['photos' => [$this->photo()]], $this->foreignOwner)->assertCreated();
        $this->send(self::URL, ['photos' => [$this->photo()]], $this->foreignOwner)->assertStatus(429)->assertJsonPath('data.reason', 'menu_photo_limit');

        $this->travelTo('2027-01-20 19:01:00'); // past midnight in Tashkent
        $this->send(self::URL, ['photos' => [$this->photo()]])->assertCreated();
    }

    /** A limit that is used up is said before a single picture is unpacked. */
    public function test_the_limits_come_before_the_pictures_are_opened(): void
    {
        config(['menu.photo.store_per_day' => 1, 'menu.photo.readings_per_import' => 1]);
        $broken = fn () => UploadedFile::fake()->createWithContent('a.jpg', 'no picture');
        $id = $this->import();
        $this->send(self::URL, ['photos' => [$broken()]])->assertStatus(429)->assertJsonPath('data.reason', 'menu_photo_limit');
        $this->send(self::URL . "/{$id}/photos/2", ['photo' => $broken()])->assertNotFound();
        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $broken()])->assertStatus(429)->assertJsonPath('data.reason', 'menu_photo_limit');
        $this->as($this->owner, 'DELETE', self::URL . "/{$id}")->assertOk();
        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $broken()])->assertStatus(409)->assertJsonPath('data.reason', 'menu_import_closed');
    }

    /** Opening pictures is the server's work: ten such requests a minute from one person, both routes together. */
    public function test_photos_are_sent_ten_times_a_minute_at_most(): void
    {
        config(['menu.photo.store_per_day' => 1, 'menu.photo.readings_per_import' => 1]);
        $id = $this->import();
        for ($i = 0; $i < 4; $i++) {
            $this->send(self::URL, ['photos' => [$this->photo()]])->assertJsonPath('data.reason', 'menu_photo_limit');
            $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo()])->assertJsonPath('data.reason', 'menu_photo_limit');
        }
        $this->send(self::URL, [])->assertUnprocessable();
        foreach ([self::URL, self::URL . "/{$id}/photos/1"] as $url) {
            $this->assertNull($this->send($url, [])->assertStatus(429)->json('data.reason'));
        }
        $this->get_($id)->assertOk();
        $this->send(self::URL, [], $this->foreignOwner)->assertUnprocessable();
        $this->travel(61)->seconds();
        $this->send(self::URL, [])->assertUnprocessable();
    }

    public function test_the_same_request_twice_is_one_import(): void
    {
        $key = ['Idempotency-Key' => '7d5b6a0e-3a53-4d1f-9a59-8a1f6b3f0a11'];
        $first = $this->send(self::URL, ['photos' => [$this->photo()]], headers: $key)->assertCreated()->json('data.id');
        $this->send(self::URL, ['photos' => [$this->photo()]], headers: $key)->assertCreated()->assertJsonPath('data.id', $first);
        $this->assertSame(1, MenuImport::count());
    }

    // --- The job ------------------------------------------------------------------------------------------------------

    public function test_one_job_for_each_photo_on_the_slow_queue(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $id = $this->import($this->photo(), $this->photo());
        Bus::assertDispatchedTimes(ReadMenuPhoto::class, 2);
        Bus::assertDispatched(fn (ReadMenuPhoto $job) => $job->queue === 'photos' && $job->tries === 1 && $job->storeId === $this->store->id);
        $this->get_($id)->assertJsonPath('data.status', 'reading')->assertJsonPath('data.items', [])->assertJsonPath('data.photos.1.status', 'reading');

        // The list grows with each photo
        [$one, $two] = MenuImportPhoto::orderBy('n')->get()->all();
        (new ReadMenuPhoto($two->id, $this->store->id))->handle();
        $this->get_($id)->assertJsonPath('data.status', 'reading')->assertJsonCount(12, 'data.items');
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", ['items' => [$this->item('2-1')], 'prices' => []])
            ->assertStatus(409)->assertJsonPath('data.reason', 'menu_import_reading');
        (new ReadMenuPhoto($one->id, $this->store->id))->handle();
        $this->get_($id)->assertJsonPath('data.status', 'ready');
    }

    public function test_a_photo_is_read_once_and_only_while_it_is_wanted(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $id = $this->import($this->photo(), $this->photo(), $this->photo());
        [$done, $replaced, $late] = MenuImportPhoto::orderBy('n')->get()->all();
        $asked = 0;
        $during = null;
        $this->reader(function () use (&$asked, &$during) {
            $asked++;
            $during?->__invoke();

            return (new FakeMenuReader)->read(new Picture('', 900, 1200), []);
        });

        (new ReadMenuPhoto($done->id, $this->store->id))->handle();
        (new ReadMenuPhoto($done->id, $this->store->id))->handle();
        $this->assertSame(1, $asked, 'the second delivery of a job does nothing');
        (new ReadMenuPhoto($late->id, $this->foreignStore->id))->handle();
        $this->assertSame(1, $asked, 'a photo is found with its store alone');

        // Replaced before its turn: not read at all
        $this->send(self::URL . "/{$id}/photos/2", ['photo' => $this->photo()])->assertOk();
        (new ReadMenuPhoto($replaced->id, $this->store->id))->handle();
        $this->assertSame([1, null], [$asked, $replaced->refresh()->dishes]);

        // Discarded while it is read: nothing written but what it cost
        $during = fn () => $this->as($this->owner, 'DELETE', self::URL . "/{$id}")->assertOk();
        (new ReadMenuPhoto($late->id, $this->store->id))->handle();
        $late->refresh();
        $this->assertSame([2, null, ['input_tokens' => 5600, 'output_tokens' => 1500]], [$asked, $late->dishes, $late->usage]);
        $this->get_($id)->assertJsonPath('data.status', 'discarded')->assertJsonPath('data.items', []);
    }

    public function test_a_photo_nobody_finished_counts_as_failed(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $id = $this->import($this->photo(), $this->photo());
        MenuImportPhoto::where('n', 1)->update(['started_at' => now()]);
        $this->travel(11)->minutes();
        // The second one waited as long, and nothing on the platform has begun since: the line stands still
        $this->get_($id)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.photos.*.status', ['failed', 'failed'])
            ->assertJsonPath('data.photos.*.reason', ['unavailable', 'unavailable']);
    }

    /** Whoever's photo it is that is being read: while the line moves nobody's place in it is lost, for an hour at most. */
    public function test_a_waiting_photo_is_given_up_only_when_the_line_stands_still(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $foreign = $this->send(self::URL, ['photos' => [$this->photo()]], $this->foreignOwner)->assertCreated()->json('data.id');
        $id = $this->import();
        $wait = function (int $minutes) use ($id) {
            $this->travel($minutes)->minutes();

            return $this->get_($id)->json('data.photos.0.status');
        };
        $this->assertSame('reading', $wait(9));
        $move = fn () => MenuImportPhoto::where('menu_import_id', $foreign)->update(['started_at' => now()]);
        $move();
        $this->assertSame('reading', $wait(9), '18 minutes in a line that moved 9 minutes ago');
        foreach (range(1, 4) as $_) {
            $move();
            $this->assertSame('reading', $wait(9));
        }
        $move();
        $this->assertSame('reading', $wait(5), '59 minutes');
        $this->assertSame('failed', $wait(2), '61 minutes, however well the line moves');
    }

    public function test_a_photo_that_has_just_come_does_not_care_how_long_nobody_was_read(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $this->import();
        MenuImportPhoto::query()->update(['started_at' => now()]);
        $this->travel(2)->days();
        $id = $this->import();
        $this->get_($id)->assertJsonPath('data.photos.0.status', 'reading');
        $this->travel(9)->minutes();
        $this->get_($id)->assertJsonPath('data.photos.0.status', 'reading');
    }

    /** The planner goes to the newest start alone, however many photos there are. */
    public function test_the_last_start_is_one_step_in_an_index(): void
    {
        DB::statement('SET LOCAL enable_seqscan = off');
        $plan = implode("\n", array_column(DB::select('EXPLAIN SELECT max(started_at) FROM menu_import_photos'), 'QUERY PLAN'));
        $this->assertMatchesRegularExpression('/Limit.*Index Only Scan Backward using menu_import_photos_started/s', $plan);
    }

    /** Switched off while the photo waited its turn: the picture does not leave, for this restaurant or for anybody. */
    public function test_a_photo_of_a_restaurant_switched_off_meanwhile_goes_nowhere(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $asked = 0;
        $this->reader(function () use (&$asked) {
            $asked++;

            return new PictureAnswer(['readable' => false, 'dishes' => []], 1, 1);
        });
        foreach ([fn () => Feature::for($this->store)->deactivate(Features::MENU_PHOTO), fn () => config(['menu.photo.enabled' => false])] as $off) {
            $id = $this->import();
            $off();
            (new ReadMenuPhoto((int) MenuImportPhoto::latest('id')->firstOrFail()->id, $this->store->id))->handle();
            Feature::for($this->store)->activate(Features::MENU_PHOTO);
            config(['menu.photo.enabled' => true]);
            $this->get_($id)->assertJsonPath('data.photos.0.status', 'failed')->assertJsonPath('data.photos.0.reason', 'unavailable');
        }
        $this->assertSame([0, 0], [$asked, MenuImportPhoto::whereNotNull('started_at')->count()], 'the count of answers that never came is not misled');
    }

    /**
     * The person was told that nobody could read it: a worker that comes after that asks nobody. What was told is written down,
     * so that it stays true once the line moves again.
     */
    public function test_a_job_that_comes_too_late_asks_nobody(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $id = $this->import($this->photo(), $this->photo());
        $told = fn () => $this->get_($id)->assertOk()->json('data.photos');
        $this->reader(fn () => $this->fail('asked'));
        $this->travel(11)->minutes();
        $before = $told();
        $this->assertSame(['failed', 'failed'], array_column($before, 'status'));
        foreach (MenuImportPhoto::orderBy('n')->pluck('id') as $photo) {
            (new ReadMenuPhoto((int) $photo, $this->store->id))->handle();
        }
        $this->assertSame($before, $told());
        $this->assertSame(0, MenuImportPhoto::whereNotNull('started_at')->count());

        // Another restaurant's photo begins
        $this->send(self::URL, ['photos' => [$this->photo()]], $this->foreignOwner)->assertCreated();
        MenuImportPhoto::latest('id')->firstOrFail()->update(['started_at' => now()]);
        $this->assertSame($before, $told());
    }

    public function test_a_photo_that_waited_long_in_a_moving_line_is_read(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $id = $this->import($this->photo(), $this->photo());
        $this->travel(35)->minutes();
        MenuImportPhoto::where('n', 1)->update(['started_at' => now()->subMinutes(4)]);
        (new ReadMenuPhoto((int) MenuImportPhoto::where('n', 2)->sole()->id, $this->store->id))->handle();
        $this->get_($id)->assertJsonPath('data.photos.1.status', 'done');
    }

    public function test_a_job_that_breaks_says_so(): void
    {
        Bus::fake([ReadMenuPhoto::class]);
        $id = $this->import();
        $job = new ReadMenuPhoto((int) MenuImportPhoto::sole()->id, $this->store->id);
        $this->assertLessThan(300, $job->timeout);
        $this->assertGreaterThan((float) config('menu.photo.timeout'), $job->timeout);
        $job->failed(null);
        $this->get_($id)->assertJsonPath('data.photos.0.reason', 'unavailable');
    }

    // --- Into the menu ------------------------------------------------------------------------------------------------

    public function test_the_checked_list_becomes_the_menu(): void
    {
        $id = $this->import();
        $revision = fn () => app(ChangeRevision::class)->store($this->store->id);
        $before = $revision();
        $this->assertSame($before, $revision());

        $body = [
            'items' => [
                $this->item('1-1', ['name' => ' Mastava ']),
                $this->item('1-5', ['name' => "To'y oshi", 'variants' => [['name' => 'yarim', 'unit' => 'piece', 'price' => 24000], ['name' => "to'liq", 'unit' => 'piece', 'price' => 38000]]]),
                $this->item('1-7', ['name' => 'Qozon kabob', 'variants' => [['name' => null, 'unit' => 'kg', 'price' => 190000]]]),
            ],
            'prices' => [['variant_id' => $this->variant->id, 'price' => 52000, 'was' => 50000]],
        ];
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $body)->assertOk()->assertJsonPath('data', ['created' => 3, 'repriced' => 1, 'already' => false]);

        $products = Product::where('store_id', $this->store->id)->where('id', '!=', $this->product->id)->orderBy('id')->get();
        $this->assertSame(['Mastava', "To'y oshi", 'Qozon kabob'], $products->pluck('name')->all());
        $this->assertSame(['active'], $products->pluck('status')->unique()->values()->all());
        $variants = fn (int $i) => $products[$i]->variants()->orderBy('id')->get()->map(fn (ProductVariant $v) => [$v->name, $v->unit->value, (int) $v->price, $v->stock, $v->is_active])->all();
        $this->assertSame([['Standart', 'piece', 28000, null, true]], $variants(0));
        $this->assertSame([['yarim', 'piece', 24000, null, true], ["to'liq", 'piece', 38000, null, true]], $variants(1));
        $this->assertSame([['Standart', 'kg', 190000, null, true]], $variants(2));
        $this->assertSame(52000, (int) $this->variant->refresh()->price);
        $this->assertNotSame($before, $revision(), 'the tills hear of it');

        $log = AuditLog::where('action', 'menu_import.applied')->sole();
        $this->assertSame([$this->store->id, $this->owner->id, ['created' => 3, 'repriced' => 1]], [$log->store_id, $log->user_id, $log->after]);

        // A second time: the first answer, nothing twice, whatever is sent
        foreach ([$body, ['items' => 'x']] as $again) {
            $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $again)->assertOk()->assertJsonPath('data', ['created' => 3, 'repriced' => 1, 'already' => true]);
        }
        // The same when both came at once and this one waited for the other's lock
        $late = app(MenuImports::class)->apply(MenuImport::sole()->forceFill(['closed' => null]), [], []);
        $this->assertSame(['created' => 3, 'repriced' => 1, 'already' => true], $late);
        $this->assertEquals(['created' => 3, 'repriced' => 1], MenuImport::sole()->result);
        $this->assertSame(4, Product::where('store_id', $this->store->id)->count());
        $this->get_($id)->assertJsonPath('data.status', 'applied')->assertJsonPath('data.result.created', 3)->assertJsonPath('data.items', []);
        $this->as($this->owner, 'GET', self::URL . '/open')->assertJsonPath('data', null);
        $this->as($this->owner, 'DELETE', self::URL . "/{$id}")->assertStatus(409)->assertJsonPath('data.reason', 'menu_import_closed');
        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo()])->assertStatus(409)->assertJsonPath('data.reason', 'menu_import_closed');
        $this->as($this->owner, 'DELETE', self::URL . "/{$id}/photos/1")->assertStatus(409);
        $this->as($this->owner, 'GET', self::URL . "/{$id}/photos/1")->assertOk(); // kept 30 days
    }

    /** A dish from a photo is what the form would have made of the same words. */
    public function test_a_dish_from_a_photo_is_as_one_from_the_form(): void
    {
        $id = $this->import();
        $variants = [['name' => 'yarim', 'unit' => 'piece', 'price' => 24000], ['name' => "to'liq", 'unit' => 'kg', 'price' => 38000]];
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", ['items' => [$this->item('1-5', ['name' => 'Osh', 'variants' => $variants])], 'prices' => []])->assertOk();
        $this->as($this->owner, 'POST', '/api/v1/owner/products', ['name' => 'Osh', 'category_id' => $this->soups->id, 'is_active' => true, 'variants' => json_encode($variants)])->assertOk();

        $rows = Product::where('name', 'Osh')->with('variants')->orderBy('id')->get()->map(function (Product $product) {
            $own = ['id', 'uuid', 'slug', 'product_id', 'created_at', 'updated_at', 'variants'];

            return [array_diff_key($product->getAttributes(), array_flip($own)), $product->variants->sortBy('id')->map(fn ($v) => array_diff_key($v->getAttributes(), array_flip($own)))->values()->all()];
        });
        $this->assertCount(2, $rows);
        $this->assertSame($rows[1], $rows[0]);
    }

    /** ҳ, ш and щ become two and more letters: the longest name still has an address of its own. */
    public function test_the_longest_name_fits(): void
    {
        $name = str_repeat('щ', 255);
        $id = $this->import();
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", ['items' => [$this->item('1-1', ['name' => $name])], 'prices' => []])->assertOk();
        $this->as($this->owner, 'POST', '/api/v1/owner/products', ['name' => $name, 'category_id' => $this->soups->id, 'variants' => json_encode([['name' => 'Standart', 'price' => 1000]])])->assertOk();
        $slugs = Product::where('name', $name)->pluck('slug')->all();
        $this->assertCount(2, array_unique($slugs));
        $this->assertSame([255, 255], array_map(strlen(...), $slugs));
    }

    public function test_a_price_that_moved_meanwhile_stops_everything(): void
    {
        $id = $this->import();
        $body = ['items' => [$this->item('1-1')], 'prices' => [['variant_id' => $this->variant->id, 'price' => 52000, 'was' => 45000]]];
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $body)->assertStatus(409)
            ->assertJsonPath('data', ['reason' => 'price_changed', 'prices' => [['variant_id' => $this->variant->id, 'price' => 50000]]]);
        $this->assertSame([1, 50000], [Product::where('store_id', $this->store->id)->count(), (int) $this->variant->refresh()->price]);

        $body['prices'][0]['was'] = 50000;
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $body)->assertOk()->assertJsonPath('data', ['created' => 1, 'repriced' => 1, 'already' => false]);
    }

    public function test_all_or_nothing(): void
    {
        $id = $this->import();
        $made = 0;
        ProductVariant::creating(function () use (&$made) {
            throw_if(++$made === 2, new \RuntimeException('the database is away'));
        });
        $body = ['items' => [$this->item('1-1'), $this->item('1-2', ['name' => "Sho'rva"])], 'prices' => [['variant_id' => $this->variant->id, 'price' => 52000, 'was' => 50000]]];
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $body)->assertStatus(500);
        $this->assertSame([1, 50000, null], [Product::where('store_id', $this->store->id)->count(), (int) $this->variant->refresh()->price, MenuImport::sole()->closed]);
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $body)->assertOk()->assertJsonPath('data.created', 2);
    }

    /** The photo was taken again while a list lay open elsewhere: its dishes are another photo's. */
    public function test_an_old_page_is_told_to_load_again(): void
    {
        $id = $this->import();
        $old = $this->item('1-1');
        $this->send(self::URL . "/{$id}/photos/1", ['photo' => $this->photo(1200, 900)])->assertOk();
        $error = $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", ['items' => [$old], 'prices' => []])->assertUnprocessable()->json('data.errors')['items.0.key'][0] ?? '';
        $this->assertStringContainsString('Sahifani yangilang', $error);
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", ['items' => [$this->item('1-1')], 'prices' => []])->assertOk();
    }

    public function test_what_apply_refuses(): void
    {
        $id = $this->import();
        $foreign = ProductVariant::create(['product_id' => Product::create(['store_id' => $this->foreignStore->id, 'category_id' => $this->soups->id, 'name' => 'X', 'slug' => 'x', 'status' => 'active'])->id, 'name' => 'Y', 'price' => 1000]);
        $closed = Category::create(['name' => 'Yopiq', 'slug' => 'yopiq', 'is_active' => false]);
        $variant = fn (array $more) => ['variants' => [$more + ['name' => null, 'unit' => 'piece', 'price' => 28000]]];
        $price = fn (array $more) => ['items' => [], 'prices' => [$more + ['variant_id' => $this->variant->id, 'price' => 1000, 'was' => 50000]]];
        $items = fn (array ...$items) => ['items' => $items, 'prices' => []];

        $bad = [
            [[], ['items', 'prices']],
            [['items' => [], 'prices' => []], ['items']],
            [$items($this->item('1-1', ['name' => ''])), ['items.0.name']],
            [$items($this->item('1-1'), $this->item('1-2', ['name' => str_repeat('a', 256)])), ['items.1.name']],
            [$items($this->item('1-1'), $this->item('1-1')), ['items.0.key', 'items.1.key']],
            [$items($this->item('7-1')), ['items.0.key']],
            [$items($this->item('1-1', ['category_id' => null])), ['items.0.category_id']],
            [$items($this->item('1-1', ['category_id' => $closed->id])), ['items.0.category_id']],
            [$items($this->item('1-1', ['category_id' => 999999])), ['items.0.category_id']],
            [$items($this->item('1-1', ['variants' => []])), ['items.0.variants']],
            [$items($this->item('1-1', $variant(['price' => null]))), ['items.0.variants.0.price']],
            [$items($this->item('1-1', $variant(['price' => 0]))), ['items.0.variants.0.price']],
            [$items($this->item('1-1', $variant(['price' => 100_000_001]))), ['items.0.variants.0.price']],
            [$items($this->item('1-1', $variant(['price' => 1000.5]))), ['items.0.variants.0.price']],
            [$items($this->item('1-1', $variant(['unit' => 'l']))), ['items.0.variants.0.unit']],
            [$items($this->item('1-1', ['variants' => [['name' => 'yarim', 'unit' => 'piece', 'price' => 1], ['name' => null, 'unit' => 'piece', 'price' => 2]]])), ['items.0.variants.1.name']],
            [$items(...array_map(fn (int $i) => $this->item("1-{$i}"), range(1, 301))), ['items']],
            [$price(['variant_id' => $foreign->id]), ['prices.0.variant_id']],
            [$price(['price' => 0]), ['prices.0.price']],
            [$price(['was' => null]), ['prices.0.was']],
        ];
        foreach ($bad as $i => [$body, $fields]) {
            $errors = $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $body)->assertUnprocessable()->json('errors');
            $this->assertSame($fields, array_keys($errors), "case {$i}");
        }
        $this->assertSame([1, null, 1000], [Product::where('store_id', $this->store->id)->count(), MenuImport::sole()->closed, (int) $foreign->refresh()->price]);

        $this->as($this->owner, 'DELETE', self::URL . "/{$id}")->assertOk()->assertJsonPath('data.status', 'discarded');
        $this->assertSame([], Storage::disk('local')->allFiles(), 'a discarded import keeps no picture');
        $this->as($this->owner, 'GET', self::URL . "/{$id}/photos/1")->assertNotFound();
        $this->as($this->owner, 'DELETE', self::URL . "/{$id}")->assertOk();
        $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", $items($this->item('1-1')))->assertStatus(409)->assertJsonPath('data.reason', 'menu_import_closed');
    }

    /** Three hundred dishes ask for no more than their own rows: no query for each while they are checked. */
    public function test_checking_a_long_list_costs_the_same_as_a_short_one(): void
    {
        $dish = ['name' => 'Taom', 'heading' => '', 'category_id' => null, 'box' => null, 'variants' => [['name' => null, 'unit' => 'piece', 'price' => 1000, 'reason' => null, 'options' => []]]];
        $id = $this->import();
        $cost = function (int $dishes) use ($id, $dish): int {
            MenuImportPhoto::query()->update(['dishes' => json_encode(array_map(fn (int $i) => ['name' => "Taom {$i}"] + $dish, range(1, $dishes)))]);
            $items = array_map(fn (int $i) => $this->item("1-{$i}", ['name' => '']), range(1, $dishes));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get_($id)->assertOk()->assertJsonCount($dishes, 'data.items');
            $this->as($this->owner, 'POST', self::URL . "/{$id}/apply", ['items' => $items, 'prices' => []])->assertUnprocessable();

            return count(DB::getQueryLog());
        };
        $this->assertSame($cost(2), $cost(150));
    }

    // --- The sweep, the command -----------------------------------------------------------------------------------------

    public function test_pictures_go_after_thirty_days(): void
    {
        $disk = Storage::disk('local');
        $applied = $this->import();
        $this->as($this->owner, 'POST', self::URL . "/{$applied}/apply", ['items' => [$this->item('1-1')], 'prices' => []])->assertOk();
        $open = $this->import();
        $disk->put('menu-imports/1/yetim.jpg', 'x');
        $disk->put('boshqa/fayl.txt', 'x');

        $this->travel(29)->days();
        $this->artisan('menu-photo:sweep')->assertSuccessful();
        $this->get_($open)->assertJsonPath('data.status', 'ready');

        $this->travel(2)->days();
        touch($disk->path('menu-imports/1/yetim.jpg'), now()->subDays(31)->getTimestamp());
        $this->send(self::URL, ['photos' => [$this->photo()]], $this->foreignOwner)->assertCreated();
        // The files keep the clock of the machine: these are written today
        $young = array_filter($disk->allFiles('menu-imports'), fn (string $path) => str_contains($path, "/{$this->foreignStore->id}/"));
        array_map(fn (string $path) => touch($disk->path($path), now()->getTimestamp()), $young);
        $this->artisan('menu-photo:sweep')->assertSuccessful();

        $this->assertSame(['boshqa/fayl.txt', ...array_values($young)], $disk->allFiles());
        $this->get_($open)->assertJsonPath('data.status', 'discarded');
        $this->get_($applied)->assertJsonPath('data.status', 'applied')->assertJsonPath('data.photos.0.dishes', 12);
        $this->as($this->owner, 'GET', self::URL . "/{$applied}/photos/1")->assertNotFound();
    }

    public function test_the_check_command(): void
    {
        $photo = $this->photo(1200, 900); // the file lives as long as this does
        $file = (string) $photo->getRealPath();
        $this->artisan('menu-photo:check', ['file' => $file])->expectsOutputToContain('zeros 5 000 / 50 000')->expectsOutputToContain('9 dishes')->assertSuccessful();
        $this->artisan('menu-photo:check', ['file' => $file . 'x'])->expectsOutputToContain('No such file')->assertFailed();
        config(['menu.photo.reader' => MenuPhoto::READER_CLAUDE, 'ai.api_key' => null]);
        $this->artisan('menu-photo:check', ['file' => $file])->expectsOutputToContain('not configured')->assertFailed();
        $this->assertSame(0, MenuImport::count());
    }

    public function test_a_switch_without_a_key_is_told_before_production(): void
    {
        $said = function (): bool {
            \Illuminate\Support\Facades\Artisan::call('app:check-production');

            return str_contains(\Illuminate\Support\Facades\Artisan::output(), 'MENU_PHOTO_ENABLED=1');
        };
        $this->assertFalse($said());
        config(['menu.photo.reader' => MenuPhoto::READER_CLAUDE, 'ai.model' => 'x', 'ai.api_key' => null]);
        $this->assertTrue($said());
        config(['menu.photo.enabled' => false]);
        $this->assertFalse($said());
    }

    // --- The product form, whose code the import shares -----------------------------------------------------------------

    public function test_the_product_form_answers_a_broken_list_as_before(): void
    {
        foreach (['5', '["osh"]', '[{"price":1000}]'] as $variants) {
            $body = ['name' => 'Osh', 'category_id' => $this->soups->id, 'variants' => $variants];
            foreach (['/api/v1/owner/products', "/api/v1/owner/products/{$this->product->id}"] as $url) {
                $response = $this->as($this->owner, 'POST', $url, $body);
                $this->assertContains($response->status(), [422, 500], "{$variants} to {$url}");
                $this->assertFalse($response->json('success') ?? false);
            }
        }
        $this->assertSame([1, 'Cheeseburger'], [Product::where('store_id', $this->store->id)->count(), $this->product->refresh()->name]);
    }
}
