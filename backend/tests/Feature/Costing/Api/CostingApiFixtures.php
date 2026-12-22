<?php

namespace Tests\Feature\Costing\Api;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Costing\Domain\CostingFixtures;

/**
 * A1: the costing endpoints (/owner/costing/*) called as the lifecycle store's owner (or another user).
 */
trait CostingApiFixtures
{
    use CostingFixtures;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function costing(string $method, string $uri, array $data = [], ?User $as = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($as ?? $this->owner, 'sanctum')->json($method, "/api/v1/owner/costing{$uri}", $data);
    }

    protected function grant(UserRole $role, Permission $permission, bool $allowed = true): void
    {
        app(PermissionService::class)->setOverride($this->store, $role, $permission, $allowed);
    }
}
