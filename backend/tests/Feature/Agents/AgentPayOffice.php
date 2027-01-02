<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Pay\AgentPayRun;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** The office that pays the agents. With AdminFixtures, AgentFixtures and AgentPayFixtures. Every number here is made up. */
trait AgentPayOffice
{
    /** How deep in transactions each run of AgentPayRun::all() was: one for each list made */
    protected array $runs = [];

    /** The settings of two lists a month with both taxes, and a run that writes nothing but what $writes does. */
    protected function setUpPayOffice(?\Closure $writes = null): void
    {
        $this->setUpAgents();
        $this->typed(['agents_payday_mid' => '27', 'agents_payday_end' => '26', 'agents_tax_percent' => '7.77', 'agents_social_percent' => '8.88']);
        $this->app->bind(AgentPayRun::class, fn () => new class(function () use ($writes) {
            $this->runs[] = DB::transactionLevel();
            $writes?->__invoke();
        }) {
            public function __construct(private readonly \Closure $work) {}

            public function all(): int
            {
                ($this->work)();

                return 0;
            }
        });
    }

    protected function typed(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'agents']);
        }
        Cache::flush();
    }

    /** A request of the office with an Idempotency-Key, a new one unless it is named. */
    protected function payJson(string $uri, string $token, array $data = [], ?string $key = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($token)->json('POST', '/api/v1/admin' . $uri, $data, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }
}
