<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use App\Enums\UserRole;
use App\Models\District;
use App\Models\Region;
use App\Models\StoreApplication;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AgentContract;

/** RIZQIM's field agents switched on, with an area, people and places. */
trait AgentFixtures
{
    protected Region $region;

    protected District $district;

    /** Of the office: who invited everybody here */
    protected User $office;

    protected function setUpAgents(): void
    {
        config(['agents.enabled' => true]);
        $this->region = Region::query()->firstOrCreate(['name_uz' => 'Agentlar viloyati']);
        $this->district = District::query()->firstOrCreate(['region_id' => $this->region->id, 'name_uz' => 'Agentlar tumani']);
        $this->office = User::factory()->create(['name' => 'Ofis', 'role' => UserRole::CUSTOMER]);
    }

    /** One who has joined and works; give `joined_at` => null for an invited one. */
    protected function makeAgent(array $with = [], string $name = 'Sardor Agent'): Agent
    {
        static $n = 0;
        $n++;
        $user = new User();
        $user->forceFill(['name' => $name, 'role' => UserRole::AGENT])->save();

        return Agent::query()->create([
            'user_id' => $user->id, 'phone' => '+99890' . str_pad((string) (7000000 + $n), 7, '0', STR_PAD_LEFT), 'telegram_id' => 5_000_000_000 + $n,
            'region_id' => $this->region->id, 'district_id' => $this->district->id, 'invited_by' => $this->office->id,
            'joined_at' => now(), 'consent_at' => now(), 'consent_version' => 'test', ...$with,
        ]);
    }

    protected function agentToken(Agent $agent): string
    {
        return $agent->user->createToken(Agents::TOKEN, ['*'], now()->addHours(12))->plainTextToken;
    }

    protected function makePlace(Agent $agent, array $with = []): AgentPlace
    {
        return AgentPlace::query()->create(['uuid' => (string) Str::uuid(), 'agent_id' => $agent->id, 'name' => 'Sinov oshxonasi', 'kind' => 'canteen', ...$with]);
    }

    protected function makeApplication(StoreApplicationStage $stage = StoreApplicationStage::APPLICATION, string $source = StoreApplication::SOURCE_AGENT): StoreApplication
    {
        return StoreApplication::query()->create(['name' => 'Sinov oshxonasi', 'format' => 'canteen', 'owner_name' => 'Karim aka', 'phone' => '+998935550011', 'source' => $source, 'stage' => $stage, 'region_id' => $this->region->id]);
    }

    /** A request of the Mini App, signed in afresh; null: nobody. */
    protected function agentJson(?Agent $agent, string $method, string $path, array $data = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return ($agent !== null ? $this->withToken($this->agentToken($agent)) : $this)->json($method, '/api/v1/agents/' . ltrim($path, '/'), $data, $headers);
    }

    /**
     * For a route that still answers its example (Http\AgentStub): the example's own request, sent for real through the route's
     * middlewares and rules, is answered with the example. Whoever writes the route takes its line away here and asks
     * AgentContract::assertAnswers() of their own tests.
     */
    protected function assertStub(string $fixture, ?Agent $agent = null, ?string $officeToken = null): void
    {
        ['method' => $method, 'path' => $path, 'query' => $query, 'body' => $body] = AgentContract::fixture($fixture)['request'];
        $body ??= [];
        $uri = $path . ($query !== null ? '?' . http_build_query($query) : '');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $token = $officeToken ?? ($agent !== null ? $this->agentToken($agent) : null);
        $headers = ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid(), ...($token !== null ? ['Authorization' => "Bearer {$token}"] : [])];
        $response = isset($body['photo'])
            ? $this->post($uri, [...$body, 'photo' => UploadedFile::fake()->image('joy.jpg', 40, 40)], $headers)
            : $this->json($method, $uri, $body, $headers);
        AgentContract::assertAnswers($fixture, $response);
        $this->assertEquals(AgentContract::fixture($fixture)['response'], $response->json());
    }
}
