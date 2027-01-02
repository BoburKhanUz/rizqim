<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPayKey;
use App\Domain\Agents\Pay\AgentPayTerms;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use App\Services\Admin\System\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** What decides the pay has versions: a change counts from the next month on and never touches what was earned. */
class PayTermsTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-11T07:00:00Z');
        $this->setUpAgents();
        $this->root = $this->confirmedSession($this->makeMember());
    }

    /** @return array<string, array{from: string, now: string|null}|null> what the answer says of each that was sent */
    private function save(array $values): array
    {
        $answer = $this->adminJson('PATCH', '/system/settings', $this->root, ['values' => $values, 'reason' => 'Sinov'])->assertOk();
        $items = collect($answer->json('data.groups'))->firstWhere('key', 'agents')['items'];

        return array_intersect_key(array_column($items, 'waits', 'key'), $values);
    }

    private function earn(AgentEntryKind $kind): void
    {
        $agent = $this->makeAgent();
        $this->makeEntry($this->makeContract($agent), $kind, '77', '2027-03-02', $this->makePlace($agent));
    }

    public function test_until_anything_was_earned_a_value_counts_from_the_beginning(): void
    {
        $this->assertSame(['agents_share_first' => null, 'agents_share_first_months' => null], $this->save(['agents_share_first' => '31', 'agents_share_first_months' => '7']));
        $this->assertNull(AgentPayTerms::load()->of(AgentEntryKind::SHARE, '2027-01-05'), 'two of the three');
        $this->save(['agents_share_later' => '0']);
        $this->save(['agents_share_first' => '33.33']);
        $this->assertSame(['33.33', '7', '0'], AgentPayTerms::load()->of(AgentEntryKind::SHARE, '2026-11-30'), 'a typo put right');
        $this->save(['agents_share_first' => '33.33']);
        $this->assertSame(4, AgentPayTerm::query()->count(), 'nothing changed: no version');
        $this->assertSame([$this->office->id + 1], AgentPayTerm::query()->distinct()->pluck('created_by')->all());

        // Another kind earned something: this one did not
        $this->earn(AgentEntryKind::OPENING);
        $this->save(['agents_share_first' => '41']);
        $this->assertSame('41', AgentPayTerms::load()->value(AgentPayKey::SHARE_FIRST, '2027-01-05'));
    }

    public function test_afterwards_a_change_counts_from_the_first_of_the_next_month(): void
    {
        $this->save(['agents_opening_sum' => '7777', 'agents_opening_orders' => '4', 'agents_opening_days' => '66']);
        $this->earn(AgentEntryKind::OPENING);

        $this->assertSame(['agents_opening_sum' => ['from' => '2027-04-01', 'now' => '7777']], $this->save(['agents_opening_sum' => '8888']));
        $this->save(['agents_opening_sum' => '9999']);
        $terms = AgentPayTerms::load();
        $this->assertSame(['7777', '7777', '9999', '9999'], array_map(fn (string $day) => $terms->value(AgentPayKey::OPENING_SUM, $day), ['2027-01-05', '2027-03-31', '2027-04-01', '2027-11-11']));
        $this->assertSame(['7777', '4', '66'], $terms->of(AgentEntryKind::OPENING, '2027-03-31'));

        // Back to what counts now, before the other ever did
        $this->save(['agents_opening_sum' => '7777']);
        $this->assertSame('7777', AgentPayTerms::load()->value(AgentPayKey::OPENING_SUM, '2027-04-02'));

        // Taken away: this kind stops with the month
        $this->assertSame(['from' => '2027-04-01', 'now' => '4'], $this->save(['agents_opening_orders' => ''])['agents_opening_orders']);
        $this->assertSame([['7777', '4', '66'], null], [AgentPayTerms::load()->of(AgentEntryKind::OPENING, '2027-03-31'), AgentPayTerms::load()->of(AgentEntryKind::OPENING, '2027-04-01')]);
    }

    /** The month turns in Tashkent, five hours before UTC. */
    public function test_the_last_second_of_a_month_is_still_of_it(): void
    {
        $this->save(['agents_floor_sum' => '5555']);
        $this->earn(AgentEntryKind::FLOOR);
        foreach (['2027-03-31T18:59:59Z' => '2027-04-01', '2027-03-31T19:00:00Z' => '2027-05-01', '2027-12-31T18:59:59Z' => '2028-01-01'] as $at => $from) {
            $this->travelTo($at);
            $value = (string) random_int(1000, 99999);
            app(SystemSettings::class)->update(['agents_floor_sum' => $value]);
            $this->assertSame([$value, $from], array_values(AgentPayTerm::query()->latest('id')->first(['value', 'from_month'])->only('value', 'from_month')), $at);
        }
        $this->travelTo('2027-12-31T18:59:59Z');
        $this->assertSame('2028-01-01', AgentPayTerms::load()->waits(AgentPayKey::FLOOR_SUM)['from'] ?? null);
        $this->travelTo('2027-12-31T19:00:00Z');
        $this->assertNull(AgentPayTerms::load()->waits(AgentPayKey::FLOOR_SUM), 'it counts');
    }

    public function test_a_setting_that_is_no_term_has_no_version(): void
    {
        $this->assertSame([], array_filter($this->save(['agents_tax_percent' => '33.33', 'agents_payday_end' => '27'])));
        $this->assertSame(0, AgentPayTerm::query()->count());
    }
}
