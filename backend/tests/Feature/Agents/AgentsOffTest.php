<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Agents;
use App\Enums\PlatformRole;
use App\Models\StoreApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** AGENTS_ENABLED off, the default: the routes are not there, and nothing else of RIZQIM asks or says anything about agents. */
class AgentsOffTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;

    /** @return list<\Illuminate\Routing\Route> */
    private function routes(string $pattern): array
    {
        $routes = array_values(array_filter(Route::getRoutes()->getRoutes(), fn ($route) => preg_match($pattern, $route->uri()) === 1));
        $this->assertNotSame([], $routes);

        return $routes;
    }

    private function uri(\Illuminate\Routing\Route $route): string
    {
        return '/' . str_replace(['{uuid}', '{id}', '{contract}', '{kind}'], [(string) Str::uuid(), '1', '1', 'stand'], $route->uri());
    }

    public function test_off_is_the_default(): void
    {
        $this->assertFalse((require config_path('agents.php'))['enabled']);
        $this->assertFalse(Agents::enabled());
    }

    /** 404 for everybody, signed in or not: before the token, and before Telegram's secret, is looked at. */
    public function test_off_the_routes_are_not_there(): void
    {
        $this->setUpAgents();
        $token = $this->agentToken($this->makeAgent());
        config(['agents.enabled' => false]);
        $routes = $this->routes('#^api/v1/(agents/|telegram/agents/)#');
        $this->assertCount(22, $routes);
        foreach ($routes as $route) {
            foreach ([$token, $this->office->createToken('t')->plainTextToken, null] as $with) {
                $this->app['auth']->forgetGuards();
                $this->flushHeaders();
                $this->json($route->methods()[0], $this->uri($route), [], array_filter(['Authorization' => $with !== null ? "Bearer {$with}" : null]))
                    ->assertNotFound()->assertJsonPath('data.reason', 'not_found');
            }
        }
        // Nor does the token open what the wall leaves open else
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertStatus(401);
    }

    public function test_off_the_control_centre_knows_nothing_of_them(): void
    {
        $root = $this->confirmedSession($this->makeMember());
        $application = StoreApplication::query()->create(['name' => 'Sinov', 'format' => 'cafe', 'owner_name' => 'Ega', 'phone' => '+998935550011', 'source' => 'website', 'stage' => 'application']);
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            if (preg_match('/\bagent(s|_places|_place_events|_contracts|_pay_terms|_payout_lists|_payouts|_disputes|_entries)\b/', $query->sql) === 1) {
                $asked[] = $query->sql;
            }
        });
        foreach ($this->routes('#^api/v1/admin/(agents|agent-places|agent-pay|agent-disputes|exports/agent-pay|store-applications/\{uuid\}/agent$)#') as $route) {
            $this->adminJson($route->methods()[0], Str::after($this->uri($route), '/api/v1/admin'), $root)->assertNotFound()->assertJsonPath('data.reason', 'not_found');
        }
        $this->assertArrayNotHasKey('agents', $this->adminJson('GET', '/me', $root)->assertOk()->json('data'));
        $card = $this->adminJson('GET', "/store-applications/{$application->uuid}", $root)->assertOk();
        $this->assertStringNotContainsString('"agent"', (string) $card->getContent());
        $this->assertSame([], $asked);
    }

    public function test_on_the_control_centre_shows_the_section_and_who_works_on_an_application(): void
    {
        $this->setUpAgents();
        $root = $this->confirmedSession($this->makeMember());
        $this->adminJson('GET', '/me', $root)->assertOk()->assertJsonPath('data.agents', true);
        $application = $this->makeApplication(source: 'website');
        $path = "/store-applications/{$application->uuid}";
        $this->assertNull($this->agentOf($root, $path));
        $place = $this->makePlace($agent = $this->makeAgent(), ['application_id' => $application->id]);
        $this->assertSame(['id' => $agent->id, 'name' => 'Sardor Agent', 'place_uuid' => $place->uuid, 'step' => 'lead', 'step_label' => 'Saytdan ariza'], $this->agentOf($root, $path));
        // Who may see the stores and not the agents sees none here either
        $card = $this->adminJson('GET', $path, $this->signIn($this->makeMember(PlatformRole::SUPPORT)))->assertOk();
        $this->assertStringNotContainsString('"agent":', (string) $card->getContent());
        $this->assertStringNotContainsString('Sardor Agent', (string) $card->getContent());
        $place->update(['released_at' => now(), 'release_reason' => 'given_up']);
        $this->assertNull($this->agentOf($root, $path));
    }

    /** @return array<string, mixed>|null */
    private function agentOf(string $root, string $path): ?array
    {
        $card = $this->adminJson('GET', $path, $root)->assertOk()->json('data');
        $card = $card['application'] ?? $card;
        $this->assertArrayHasKey('agent', $card);

        return $card['agent'];
    }
}
