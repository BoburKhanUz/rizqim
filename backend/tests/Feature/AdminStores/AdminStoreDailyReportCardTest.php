<?php

namespace Tests\Feature\AdminStores;

use App\Enums\PlatformRole;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave H B2: the platform's store card says how the store's last daily owner report ended.
 */
class AdminStoreDailyReportCardTest extends TestCase
{
    use RefreshDatabase;
    use AdminStoresFixtures;

    public function test_the_card_shows_the_last_daily_report_with_its_time_and_status(): void
    {
        $store = $this->makeStore(['name' => 'Hisobotli kafe'], $this->region());
        $token = $this->signIn($this->makeMember(PlatformRole::SUPPORT));

        $none = $this->adminJson('GET', "/stores/{$store->id}", $token)->assertOk();
        $this->assertSame([false, null, null], [$none->json('data.daily_report.enabled'), $none->json('data.daily_report.next_due_at'), $none->json('data.daily_report.last')]);

        OwnerReportSetting::forceCreate(['store_id' => $store->id, 'enabled' => true, 'next_due_at' => now()->addHours(5)]);
        OwnerReportRun::forceCreate(['store_id' => $store->id, 'business_date' => '2026-12-18', 'status' => 'sent', 'due_at' => now()->subDays(2), 'sent_at' => now()->subDays(2)]);
        OwnerReportRun::forceCreate(['store_id' => $store->id, 'business_date' => '2026-12-19', 'status' => 'failed', 'due_at' => now()->subDay(), 'error' => 'chat not found']);

        $card = $this->adminJson('GET', "/stores/{$store->id}", $token)->assertOk();
        $this->assertTrue($card->json('data.daily_report.enabled'));
        $this->assertNotNull($card->json('data.daily_report.next_due_at'));
        $this->assertSame(['2026-12-19', 'failed', null], [
            $card->json('data.daily_report.last.business_date'),
            $card->json('data.daily_report.last.status'),
            $card->json('data.daily_report.last.sent_at'),
        ]);
        $this->assertNotNull($card->json('data.daily_report.last.due_at'));
        $this->assertStringNotContainsString('chat not found', $card->getContent());
    }
}
