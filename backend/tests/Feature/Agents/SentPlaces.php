<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\PlatformRole;
use App\Enums\StoreApplicationStage;
use App\Models\Category;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Testing\TestResponse;

/** A place an agent has sent, whole enough for the office to approve it, and the office that does. */
trait SentPlaces
{
    /** @var list<array{string, string}> phone, text */
    protected array $sms = [];

    protected bool $smsWorks = true;

    protected function prepareSentPlaces(): void
    {
        $this->setUpAgents();
        config(['services.telegram.bot_username' => 'rizqim_test_bot']);
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $text) {
            $this->sms[] = [$phone, $text];

            return $this->smsWorks;
        });
    }

    protected function sentPlace(Agent $agent, array $with = [], array $work = [], ?string $source = null): AgentPlace
    {
        static $n = 0;
        $n++;
        $phone = $with['owner_phone'] ?? '+99893600' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        $category = Category::query()->firstOrCreate(['slug' => 'agent-issiq'], ['name' => 'Issiq taomlar', 'is_active' => true]);
        $application = $this->makeApplication(StoreApplicationStage::REVIEW, $source ?? 'agent');
        $application->forceFill(['phone' => $phone, 'name' => $with['name'] ?? "Sinov oshxonasi {$n}", 'checklist' => ['contacted' => ['done_at' => now()->toIso8601String()]]])->save();

        return $this->makePlace($agent, [
            'name' => "Sinov oshxonasi {$n}", 'application_id' => $application->id, 'lat' => 41.2 + $n / 20, 'lng' => 69.2, 'address' => "Sinov ko'chasi, {$n}", 'district_id' => $this->district->id,
            'owner_name' => 'Karim aka', 'owner_phone' => $phone, 'photo_path' => 'agents/x.jpg', 'photo_at' => now(),
            'menu' => [
                ['key' => 'a', 'name' => 'Osh', 'price' => '35000.00', 'category_id' => $category->id],
                ['key' => 'b', 'name' => 'Choy', 'price' => '3000.00', 'category_id' => $category->id],
            ],
            'work' => [
                'delivery' => true, 'pickup' => true, 'delivery_fee' => '12000.00', 'open' => '00:00', 'close' => '00:00',
                'staff' => ['self' => false, 'name' => 'Dilnoza', 'phone' => '+99893700' . str_pad((string) $n, 4, '0', STR_PAD_LEFT)], ...$work,
            ],
            'consent_at' => now()->subDay(), 'consent_via' => 'sms', 'consent_terms' => ['words' => 'Sinov matni'], 'reserved_until' => now()->addDays(3), 'submitted_at' => now()->subHours(2),
            ...$with,
        ])->refresh();
    }

    protected function approve(AgentPlace $place, string $token, array $with = []): TestResponse
    {
        return $this->adminJson('POST', "/agent-places/{$place->uuid}/approve", $token, ['version' => $place->version, 'called' => true, 'tin' => '305123456', 'legal_name' => '"SINOV TAOM" MCHJ', ...$with]);
    }

    /** Approved by the office: the restaurant is made and hidden. */
    protected function approvedPlace(Agent $agent, array $with = [], array $work = []): AgentPlace
    {
        $place = $this->sentPlace($agent, $with, $work);
        $this->approve($place, $this->confirmedSession($this->makeMember(PlatformRole::SALES)), ['tin' => (string) (300_000_000 + $place->id)])->assertOk();

        return $place->refresh();
    }

    protected function storeOf(AgentPlace $place): Store
    {
        return Store::query()->findOrFail($place->application()->firstOrFail()->store_id);
    }

    protected function staffOf(AgentPlace $place, string $role = 'owner'): User
    {
        return User::query()->where('store_id', $this->storeOf($place)->id)->where('role', $role)->firstOrFail();
    }

    /** What the staff tap in the partner app or the panel. */
    protected function moveOrder(User $staff, Order $order, string $status, array $with = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($staff->createToken('panel')->plainTextToken)->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => $status, ...$with]);
    }
}
