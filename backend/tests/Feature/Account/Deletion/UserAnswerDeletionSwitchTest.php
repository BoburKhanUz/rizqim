<?php

namespace Tests\Feature\Account\Deletion;

use App\Enums\UserRole;
use App\Models\User;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Phase 9, C0-S2: GET /user says whether "delete my account" can be offered to this account (`account_deletion:
 * true`): the setting is on and it is a customer's own account. Nothing at all is said otherwise.
 */
class UserAnswerDeletionSwitchTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function answerFor(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->getJson('/api/v1/user')->assertOk()->json('data');
    }

    public function test_the_answer_offers_the_deletion_only_where_it_can_be_asked_for(): void
    {
        $this->setUpLifecycleStore();
        $customer = $this->customer->fresh();

        config(['account_deletion.enabled' => false]);
        $off = $this->answerFor($customer);
        $this->assertSame(['user', 'store', 'sms_verification_required'], array_keys($off));

        config(['account_deletion.enabled' => true]);
        $this->assertSame($off + ['account_deletion' => true], $this->answerFor($customer));

        // POST /me/deletion refuses these (409 staff_account): nothing to offer
        $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN]);
        foreach ([$this->owner, $this->manager, $this->courier, $admin] as $staff) {
            $this->assertArrayNotHasKey('account_deletion', $this->answerFor($staff->fresh()), $staff->role->value);
        }
    }

    public function test_the_api_document_names_the_field(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === 'api/v1/user' && in_array('GET', $route->methods(), true));
        $type = (new \ReflectionFunction($route->getAction('uses')))->getAttributes(ApiDocResponse::class)[0]->getArguments()['type'];

        $this->assertStringContainsString('account_deletion?: bool', $type);
    }
}
