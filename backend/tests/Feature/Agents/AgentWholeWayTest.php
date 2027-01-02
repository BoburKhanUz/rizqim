<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\AgentPlace;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** The whole way over the real routes, nothing put in by hand: from the agent's invitation to a customer's order in the restaurant they opened. */
class AgentWholeWayTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentLaunches;
    use RefreshDatabase;
    use SentPlaces;

    private const OWNER = '+998935550011';

    private const STAFF = '+998935550012';

    private string $token;

    public function test_from_the_invitation_to_a_customers_order(): void
    {
        $this->freezeSecond();
        $this->prepareSentPlaces();
        $this->setUpBots();
        Storage::fake(AgentPlace::PHOTO_DISK);
        $category = Category::query()->create(['name' => 'Issiq taomlar', 'slug' => 'issiq', 'is_active' => true]);
        $office = $this->confirmedSession($this->makeMember(PlatformRole::SUPERADMIN));

        // The office invites, the agent opens the link from their SMS
        $link = $this->adminJson('POST', '/agents', $office, ['name' => 'Sardor Agent', 'phone' => '+998901112233', 'region_id' => $this->region->id])->assertSuccessful()->json('data.invite_link');
        $this->assertStringContainsString($link, $this->lastSms('+998901112233'));
        $launch = $this->launch(7001, substr($link, strpos($link, 'i_')));
        $this->enter($launch)->assertOk()->assertJsonPath('data.token', null);
        $this->token = $this->enter($launch, 'test')->assertOk()->json('data.token');

        // A draft, its picture, the owner's word, and to the office
        $uuid = (string) Str::uuid();
        $this->agent('PUT', $uuid, ['version' => null, 'name' => 'Baraka oshxonasi', 'kind' => 'canteen'])->assertOk()->assertJsonPath('data.step', 'draft');
        $this->agent('POST', "{$uuid}/photo", ['kind' => 'outside', 'photo' => UploadedFile::fake()->image('joy.jpg', 60, 60)])->assertOk();
        $this->agent('PUT', $uuid, [
            'version' => 1, 'point' => ['lat' => 41.2756, 'lng' => 69.2034], 'address' => "Sinov ko'chasi, 1", 'district_id' => $this->district->id, 'owner_name' => 'Karim aka', 'owner_phone' => '93 555 00 11',
            'menu' => [['key' => 'a', 'name' => 'Osh', 'price' => 35000, 'category_id' => $category->id], ['key' => 'b', 'name' => 'Choy', 'price' => 3000, 'category_id' => $category->id]],
            'work' => ['delivery' => false, 'pickup' => true, 'open' => '00:00', 'close' => '00:00', 'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => '93 555 00 12']],
        ])->assertOk()->assertJsonPath('data.missing.*.key', ['consent']);
        $this->agent('POST', "{$uuid}/consent/send", ['channel' => 'auto'])->assertOk();
        $this->assertSame(1, preg_match('/ayting: (\d{6})\b/', $this->lastSms(self::OWNER), $code));
        $this->agent('POST', "{$uuid}/consent", ['code' => $code[1]])->assertOk()->assertJsonPath('data.step', 'agreed')->assertJsonPath('data.missing', []);
        $this->agent('POST', "{$uuid}/submit")->assertOk()->assertJsonPath('data.step', 'in_review');

        // The office reads what the owner was told, and approves: a restaurant nobody sees yet
        $words = $this->adminJson('GET', "/agent-places/{$uuid}", $office)->assertOk()->json('data.facts.consent.words');
        $this->assertSame(str_replace($code[1], '******', $this->lastSms(self::OWNER)), $words);
        $place = AgentPlace::query()->where('uuid', $uuid)->sole();
        $this->approve($place, $office)->assertOk();
        $store = $this->storeOf($place);
        $this->assertSame([StoreStatus::PENDING, false], [$store->status, (bool) $store->is_active]);
        $this->order($store)->assertStatus(400);

        // The staff, the stand, and the test order taken on by the one who works there
        $this->agent('POST', "{$uuid}/checks", ['staff_trained' => true])->assertOk();
        $this->agent('POST', "{$uuid}/photo", ['kind' => 'stand', 'photo' => UploadedFile::fake()->image('stend.jpg', 60, 60)])->assertOk();
        $this->agent('POST', "{$uuid}/open")->assertStatus(422)->assertJsonPath('data.missing.*.key', ['alarm', 'test_order']);
        $this->agent('POST', "{$uuid}/test-order")->assertOk()->assertJsonPath('data.state', 'waiting');
        $staff = User::query()->where('store_id', $store->id)->where('phone', self::STAFF)->sole();
        $test = Order::query()->where('store_id', $store->id)->sole();
        $this->moveOrder($staff, $test, 'accepted')->assertOk();
        $this->agent('GET', $uuid)->assertOk()->assertJsonPath('data.checks.can_open', true);
        $this->agent('POST', "{$uuid}/open")->assertOk()->assertJsonPath('data.step', 'open');

        // A customer's own order in it
        $this->order($store)->assertSuccessful();
        $order = Order::query()->where('store_id', $store->id)->whereKeyNot($test->id)->sole();
        $this->moveOrder($staff, $order, 'accepted')->assertOk();
        $this->assertSame([OrderStatus::ACCEPTED, '35000.00'], [$order->refresh()->status, (string) $order->total_price]);
        $this->assertSame(['created', 'consented', 'submitted', 'approved', 'test_passed', 'opened'], array_column($this->agent('GET', $uuid)->json('data.events'), 'kind'));
    }

    private function agent(string $method, string $path, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $request = $this->withToken($this->token)->withHeader('Idempotency-Key', (string) Str::uuid());

        return isset($body['photo']) ? $request->post("/api/v1/agents/places/{$path}", $body, ['Accept' => 'application/json']) : $request->json($method, "/api/v1/agents/places/{$path}", $body);
    }

    private function order(Store $store): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $dish = $store->products()->where('name', 'Osh')->sole()->variants()->sole();

        return $this->withToken(User::factory()->create(['role' => UserRole::CUSTOMER])->createToken('x')->plainTextToken)->postJson('/api/v1/orders', [
            'store_id' => $store->id, 'branch_id' => $store->branches()->sole()->id, 'type' => 'pickup', 'payment_method' => 'cash', 'items' => [['variant_id' => $dish->uuid, 'quantity' => 1]],
        ]);
    }

    private function lastSms(string $phone): string
    {
        $texts = array_column(array_filter($this->sms, fn (array $sms) => $sms[0] === $phone), 1);
        $this->assertNotSame([], $texts, "No SMS to {$phone}");

        return (string) end($texts);
    }
}
