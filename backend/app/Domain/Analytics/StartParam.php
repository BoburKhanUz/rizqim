<?php

namespace App\Domain\Analytics;

/**
 * A Telegram start parameter (the Mini App's `start_param`, the bot's `/start <payload>`) reduced to its kind, and for
 * the two links that can attribute a new customer, the value step 4 resolves (docs/ANALYTICS_PLAN.md A.4, T3 design 2).
 * Nothing else of the raw value is kept.
 *
 * Grammar (one prefix, so one launch has one kind; compared lower-case):
 *
 *   campaign      "c_" code        code = [a-z0-9_]{3,32}           -> CAMPAIGN, campaignCode
 *   store         "s_" uuid        stores.uuid, hyphenated          -> STORE, storeUuid (the customer link of a store)
 *   referral      "rizqim_" | "ref_" | "referrer_" digits           -> REFERRAL (ReferralService reads the id itself)
 *   invite        "invite_" token                                    -> INVITE (users.telegram_invite_token)
 *   legacy store  "store_" uuid                                      -> STORE, storeUuid NULL: the login's store
 *                                                                       context and the bot's "bind this group chat"
 *                                                                       link; never attributed
 *   anything else                                                    -> UNKNOWN (a bare invite token is one of these;
 *                                                                       the invite lookup finds it by itself)
 *
 * Telegram allows 64 characters of [A-Za-z0-9_-] for a bot `start` and 512 for `startapp`; every link we build fits 64.
 * An `s_` that is not followed by a uuid is still of kind STORE (what an old Mini App reports) but resolves to nothing.
 */
final class StartParam
{
    /** Public: used in validation rules (Scramble cannot read a private constant) */
    public const CAMPAIGN_CODE = '/^[a-z0-9_]{3,32}$/';

    public const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private function __construct(
        public readonly StartKind $kind,
        public readonly ?string $campaignCode = null,
        public readonly ?string $storeUuid = null,
    ) {}

    public static function parse(?string $param): self
    {
        if ($param === null || $param === '') {
            return new self(StartKind::NONE);
        }
        // Telegram limits start_param to 512 characters; anything longer is no link of ours
        if (strlen($param) > 512) {
            return new self(StartKind::UNKNOWN);
        }
        $lower = strtolower($param);
        if (str_starts_with($lower, 'c_')) {
            $code = substr($lower, 2);

            return preg_match(self::CAMPAIGN_CODE, $code) === 1 ? new self(StartKind::CAMPAIGN, $code) : new self(StartKind::UNKNOWN);
        }
        foreach (['ref_', 'referrer_', 'rizqim_'] as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return new self(StartKind::REFERRAL);
            }
        }
        if (str_starts_with($lower, 'invite_')) {
            return new self(StartKind::INVITE);
        }
        // The group-binding / store-context link: a store's kind, never a store to attribute to
        if (str_starts_with($lower, 'store_')) {
            return new self(StartKind::STORE);
        }
        if (str_starts_with($lower, 's_')) {
            $uuid = substr($lower, 2);

            return new self(StartKind::STORE, null, preg_match(self::UUID, $uuid) === 1 ? $uuid : null);
        }

        return new self(StartKind::UNKNOWN);
    }

    /** A campaign link or a store's customer link: the only launches step 4 resolves */
    public function attributable(): bool
    {
        return $this->campaignCode !== null || $this->storeUuid !== null;
    }

    public static function forCampaign(string $code): string
    {
        return 'c_' . $code;
    }

    public static function forStore(string $uuid): string
    {
        return 's_' . strtolower($uuid);
    }
}
