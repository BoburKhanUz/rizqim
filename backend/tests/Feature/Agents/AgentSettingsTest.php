<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentPayKey;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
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

    private const KEYS = ['agents_reserve_days', 'agents_min_dishes', 'agents_point_radius_m', 'agents_pay_text', 'agents_office_contact', ...self::PAY];

    private const PAY = [
        'agents_opening_sum', 'agents_opening_orders', 'agents_opening_days', 'agents_share_first', 'agents_share_first_months', 'agents_share_later', 'agents_floor_sum', 'agents_floor_months', 'agents_floor_places',
        'agents_tax_percent', 'agents_social_percent', 'agents_payday_mid', 'agents_payday_end', 'agents_dispute_days',
    ];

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
            // Nor is a number of ours told in the words beside it: only what the field takes
            $this->assertDoesNotMatchRegularExpression('/\d/', SystemSettings::EDITABLE[$key]['label'] . preg_replace("/ [\d ]+ dan [\d ]+ gacha (butun )?son/", '', SystemSettings::EDITABLE[$key]['description']), $key);
        }
        foreach ($this->group()['items'] as $item) {
            $this->assertEmpty($item['value'] ?? null, $item['key']);
        }
        $this->assertSame([null, null, null, null, null], [AgentSettings::reserveDays(), AgentSettings::minDishes(), AgentSettings::pointRadius(), AgentSettings::payText(), AgentSettings::officeContact()]);
        $this->assertSame([null, null, null, null, null], [AgentSettings::taxPercent(), AgentSettings::socialPercent(), AgentSettings::payDayMid(), AgentSettings::payDayEnd(), AgentSettings::disputeDays()]);
        // Each term of the pay is a setting, and only those wait for the next month
        $waits = array_column(array_filter($this->group()['items'], fn (array $item) => array_key_exists('waits', $item)), 'waits', 'key');
        $this->assertSame(array_fill_keys(array_map(fn (AgentPayKey $key) => $key->setting(), AgentPayKey::cases()), null), $waits);
        $this->assertSame([], array_diff(array_keys($waits), self::PAY));
    }

    public function test_what_the_superadmin_typed_is_read(): void
    {
        config(['agents.enabled' => true]);
        $rules = SystemSettings::valueRules();
        foreach (['agents_reserve_days' => ['0', '-1', '7.5', 'uch'], 'agents_office_contact' => ['901234567', 'rizqim'], 'agents_point_radius_m' => ['000'],
            'agents_opening_sum' => ['0', '-5', '7.5', '77 777'], 'agents_floor_places' => ['0', '100'], 'agents_opening_days' => ['0', '1000'], 'agents_share_first' => ['100', '7,', '7,555', '7.555', '-1', '07'], 'agents_tax_percent' => ['100', '7.'],
            'agents_payday_mid' => ['15', '29'], 'agents_payday_end' => ['0', '29'], 'agents_dispute_days' => ['0']] as $key => $wrong) {
            foreach ($wrong as $value) {
                $this->assertTrue(Validator::make(['values' => [$key => $value]], ["values.{$key}" => $rules["values.{$key}"]])->fails(), "{$key} = {$value}");
            }
        }
        foreach (['agents_reserve_days' => '77', 'agents_min_dishes' => '66', 'agents_point_radius_m' => '5555', 'agents_pay_text' => ' Sinov matni ', 'agents_office_contact' => '@sinov_ofis',
            'agents_tax_percent' => '0', 'agents_social_percent' => '33.3', 'agents_payday_mid' => '27', 'agents_payday_end' => '26', 'agents_dispute_days' => '88'] as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'agents']);
        }
        Cache::flush();
        $this->assertSame([77, 66, 5555, 'Sinov matni', '@sinov_ofis'], [AgentSettings::reserveDays(), AgentSettings::minDishes(), AgentSettings::pointRadius(), AgentSettings::payText(), AgentSettings::officeContact()]);
        // Nothing is withheld, and nobody has said what is: not the same
        $this->assertSame(['0.00', '33.30', 27, 26, 88], [AgentSettings::taxPercent(), AgentSettings::socialPercent(), AgentSettings::payDayMid(), AgentSettings::payDayEnd(), AgentSettings::disputeDays()]);
    }

    /** The limits stand beside the field and are the rule's own. */
    public function test_the_limits_of_a_number_are_said_and_true(): void
    {
        config(['agents.enabled' => true]);
        $rules = SystemSettings::valueRules();
        foreach (array_diff(self::KEYS, ['agents_pay_text', 'agents_office_contact']) as $key) {
            $this->assertSame(1, preg_match("/ ([\d ]+) dan ([\d ]+) gacha /", SystemSettings::EDITABLE[$key]['description'], $said), $key);
            [$from, $to] = [(int) str_replace(' ', '', $said[1]), (int) str_replace(' ', '', $said[2])];
            $takes = fn (int $value): bool => Validator::make(['values' => [$key => (string) $value]], ["values.{$key}" => $rules["values.{$key}"]])->passes();
            $this->assertSame([false, true, true, false], [$takes($from - 1), $takes($from), $takes($to), $takes($to + 1)], $key);
        }
    }

    public function test_a_comma_in_a_per_cent_is_a_point(): void
    {
        config(['agents.enabled' => true]);
        $token = $this->confirmedSession($this->makeMember());
        $save = fn (string $value) => $this->adminJson('PATCH', '/system/settings', $token, ['values' => ['agents_share_first' => $value, 'agents_tax_percent' => $value], 'reason' => 'Sinov'])->assertOk();
        $save('33,3');
        $this->assertSame(['33.3', '33.30'], [Setting::query()->where('key', 'agents_share_first')->value('value'), AgentSettings::taxPercent()]);
        $save('33.3');
        $this->assertSame([1, '33.3'], [AgentPayTerm::query()->count(), AgentPayTerm::query()->sole()->value], 'the same value');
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
