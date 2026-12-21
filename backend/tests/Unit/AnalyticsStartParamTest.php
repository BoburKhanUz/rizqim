<?php

namespace Tests\Unit;

use App\Domain\Analytics\AnalyticsPlatform;
use App\Domain\Analytics\StartKind;
use App\Domain\Analytics\StartParam;
use PHPUnit\Framework\TestCase;

/**
 * Wave P, step 2 (docs/ANALYTICS_PLAN.md 2-bo'lim 5-band, A.4): the Mini App's start_param is reduced to its kind (and a
 * campaign code for step 4's lookup); the raw value is never kept. The platform name is reduced to a small code.
 */
class AnalyticsStartParamTest extends TestCase
{
    public function test_every_known_start_param_shape_has_its_kind(): void
    {
        $cases = [
            [null, StartKind::NONE, null],
            ['', StartKind::NONE, null],
            ['c_tg_ads_1', StartKind::CAMPAIGN, 'tg_ads_1'],
            ['C_Insta2026', StartKind::CAMPAIGN, 'insta2026'],
            ['c_ab', StartKind::UNKNOWN, null], // too short for a campaign code
            ['c_bad-code', StartKind::UNKNOWN, null],
            ['ref_42', StartKind::REFERRAL, null],
            ['REFERRER_42', StartKind::REFERRAL, null],
            ['rizqim_42', StartKind::REFERRAL, null],
            ['invite_abc123', StartKind::INVITE, null],
            ['store_9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', StartKind::STORE, null],
            ['s_12', StartKind::STORE, null],
            ['something_else', StartKind::UNKNOWN, null],
            [str_repeat('x', 600), StartKind::UNKNOWN, null],
        ];
        foreach ($cases as [$param, $kind, $code]) {
            $parsed = StartParam::parse($param);
            $this->assertSame($kind, $parsed->kind, (string) $param);
            $this->assertSame($code, $parsed->campaignCode, (string) $param);
        }
    }

    /** T3 step 4: the grammar of design section 2, row by row */
    public function test_only_a_campaign_code_and_a_stores_customer_link_are_attributable(): void
    {
        $uuid = '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d';
        $cases = [
            // param, kind, campaign code, store uuid
            ['c_tg_ads_1', StartKind::CAMPAIGN, 'tg_ads_1', null],
            ['c_' . str_repeat('a', 32), StartKind::CAMPAIGN, str_repeat('a', 32), null],
            ['c_' . str_repeat('a', 33), StartKind::UNKNOWN, null, null],
            ['c_ab', StartKind::UNKNOWN, null, null],
            ['c_', StartKind::UNKNOWN, null, null],
            ['s_' . $uuid, StartKind::STORE, null, $uuid],
            ['S_' . strtoupper($uuid), StartKind::STORE, null, $uuid],
            // An s_ that is no uuid: a store's kind (what an old app reports), nothing to resolve
            ['s_12', StartKind::STORE, null, null],
            ['s_' . $uuid . 'x', StartKind::STORE, null, null],
            ['s_' . str_replace('-', '', $uuid), StartKind::STORE, null, null],
            // The group-binding / store-context link never yields a store to attribute to
            ['store_' . $uuid, StartKind::STORE, null, null],
            ['STORE_' . $uuid, StartKind::STORE, null, null],
            ['rizqim_42', StartKind::REFERRAL, null, null],
            ['ref_42', StartKind::REFERRAL, null, null],
            ['referrer_42', StartKind::REFERRAL, null, null],
            ['invite_' . $uuid, StartKind::INVITE, null, null],
            // A bare invite token, and an invite token that happens to look like nothing of ours
            [$uuid, StartKind::UNKNOWN, null, null],
            ['invite_c_tg_ads_1', StartKind::INVITE, null, null],
            ['ref_c_tg_ads_1', StartKind::REFERRAL, null, null],
        ];
        foreach ($cases as [$param, $kind, $code, $storeUuid]) {
            $parsed = StartParam::parse($param);
            $this->assertSame($kind, $parsed->kind, $param);
            $this->assertSame($code, $parsed->campaignCode, $param);
            $this->assertSame($storeUuid, $parsed->storeUuid, $param);
            $this->assertSame($code !== null || $storeUuid !== null, $parsed->attributable(), $param);
        }

        // Telegram's limits: every link we build fits the bot's 64 characters; 512 is the Mini App's
        $this->assertSame(38, strlen(StartParam::forStore($uuid)));
        $this->assertLessThanOrEqual(64, strlen(StartParam::forCampaign(str_repeat('a', 32))));
        $this->assertSame(StartKind::CAMPAIGN, StartParam::parse(StartParam::forCampaign('abc'))->kind);
        $this->assertSame($uuid, StartParam::parse(StartParam::forStore(strtoupper($uuid)))->storeUuid);
        $this->assertSame(StartKind::UNKNOWN, StartParam::parse('c_abc' . str_repeat('x', 510))->kind);
        $this->assertFalse(StartParam::parse(str_repeat('x', 513))->attributable());

        // user_attributions.start_kind: only what a first touch can be
        $this->assertSame([1, 2, 3], [StartKind::CAMPAIGN->code(), StartKind::REFERRAL->code(), StartKind::STORE->code()]);
        $this->assertNull(StartKind::INVITE->code());
        $this->assertNull(StartKind::NONE->code());
        $this->assertNull(StartKind::UNKNOWN->code());
    }

    public function test_platform_names_map_to_codes_and_anything_else_is_unknown(): void
    {
        $this->assertSame(AnalyticsPlatform::IOS, AnalyticsPlatform::fromTelegram('ios'));
        $this->assertSame(AnalyticsPlatform::ANDROID, AnalyticsPlatform::fromTelegram('android'));
        $this->assertSame(AnalyticsPlatform::ANDROID, AnalyticsPlatform::fromTelegram('android_x'));
        $this->assertSame(AnalyticsPlatform::TDESKTOP, AnalyticsPlatform::fromTelegram('tdesktop'));
        $this->assertSame(AnalyticsPlatform::MACOS, AnalyticsPlatform::fromTelegram('macos'));
        $this->assertSame(AnalyticsPlatform::WEB, AnalyticsPlatform::fromTelegram('webk'));
        $this->assertSame(AnalyticsPlatform::WEBA, AnalyticsPlatform::fromTelegram('weba'));
        $this->assertSame(AnalyticsPlatform::UNKNOWN, AnalyticsPlatform::fromTelegram('tizen'));
        $this->assertSame(AnalyticsPlatform::UNKNOWN, AnalyticsPlatform::fromTelegram('IOS '));
    }
}
