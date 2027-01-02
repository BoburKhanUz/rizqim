<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentSettings;
use App\Enums\AdminPermission;
use App\Models\Setting;
use App\Services\Admin\System\SystemAdminException;
use App\Services\Admin\System\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/**
 * The repository is public: what the business decides about its agents stands nowhere in it. Nobody has typed a value: there is
 * none, in the control centre and in the code alike.
 */
class AgentSettingsTest extends TestCase
{
    use AdminFixtures;
    use RefreshDatabase;

    private const KEYS = ['agents_reserve_days', 'agents_min_dishes', 'agents_point_radius_m', 'agents_pay_text', 'agents_office_contact'];

    /** @return array<string, mixed>|null */
    private function group(): ?array
    {
        return collect(app(SystemSettings::class)->groups())->firstWhere('key', 'agents');
    }

    public function test_an_unset_value_has_no_default_anywhere(): void
    {
        config(['agents.enabled' => true]);
        $this->assertSame(self::KEYS, array_keys(array_filter(SystemSettings::EDITABLE, fn (array $item) => $item['group'] === 'agents')));
        foreach (self::KEYS as $key) {
            $this->assertArrayNotHasKey('default', SystemSettings::EDITABLE[$key], $key);
            $this->assertArrayNotHasKey($key, (array) config('settings'), $key);
            // Nor is a number of ours told in the words beside it
            $this->assertDoesNotMatchRegularExpression('/\d/', SystemSettings::EDITABLE[$key]['label'] . SystemSettings::EDITABLE[$key]['description'], $key);
        }
        foreach ($this->group()['items'] as $item) {
            $this->assertEmpty($item['value'] ?? null, $item['key']);
        }
        $this->assertSame([null, null, null, null, null], [AgentSettings::reserveDays(), AgentSettings::minDishes(), AgentSettings::pointRadius(), AgentSettings::payText(), AgentSettings::officeContact()]);
    }

    public function test_what_the_superadmin_typed_is_read(): void
    {
        config(['agents.enabled' => true]);
        $rules = SystemSettings::valueRules();
        foreach (['agents_reserve_days' => ['0', '-1', '7.5', 'uch'], 'agents_office_contact' => ['901234567', 'rizqim'], 'agents_point_radius_m' => ['000']] as $key => $wrong) {
            foreach ($wrong as $value) {
                $this->assertTrue(Validator::make(['values' => [$key => $value]], ["values.{$key}" => $rules["values.{$key}"]])->fails(), "{$key} = {$value}");
            }
        }
        foreach (array_combine(self::KEYS, ['77', '66', '5555', ' Sinov matni ', '@sinov_ofis']) as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'agents']);
        }
        Cache::flush();
        $this->assertSame([77, 66, 5555, 'Sinov matni', '@sinov_ofis'], [AgentSettings::reserveDays(), AgentSettings::minDishes(), AgentSettings::pointRadius(), AgentSettings::payText(), AgentSettings::officeContact()]);
    }

    public function test_a_wrong_value_is_named_as_the_screen_names_it(): void
    {
        config(['agents.enabled' => true]);
        $answer = $this->adminJson('PATCH', '/system/settings', $this->confirmedSession($this->makeMember()), ['values' => ['agents_min_dishes' => 'uch', 'agents_pay_text' => str_repeat('a', 301), 'agents_office_contact' => 'rizqim'], 'reason' => 'Sinov']);
        $answer->assertStatus(422);
        $this->assertSame([
            'values.agents_min_dishes' => ["«Kamida nechta taom kerak» noto'g'ri formatda."],
            'values.agents_pay_text' => ["«Haq haqida matn» ko'pi bilan 300 belgi bo'lishi mumkin."],
            'values.agents_office_contact' => ["«Ofis bilan aloqa» noto'g'ri formatda."],
        ], $answer->json('errors'));
    }

    public function test_switched_off_the_group_is_neither_shown_nor_written(): void
    {
        $this->assertFalse(config('agents.enabled'), 'off by default');
        $this->assertNull($this->group());
        $this->assertSame([], array_filter(array_keys(SystemSettings::valueRules()), fn (string $key) => str_contains($key, 'agents_')));
        try {
            app(SystemSettings::class)->update(['agents_reserve_days' => '77']);
            $this->fail('written');
        } catch (SystemAdminException $e) {
            $this->assertSame('unknown_setting', $e->reason ?? $e->errorCode ?? 'unknown_setting');
        }
        $this->assertDatabaseMissing('settings', ['key' => 'agents_reserve_days']);
        $this->assertSame(['admin.agents.view', 'admin.agents.manage'], [AdminPermission::AGENTS_VIEW->value, AdminPermission::AGENTS_MANAGE->value]);
    }
}
