<?php

namespace App\Domain\Analytics\Attribution;

use App\Domain\Analytics\EventIngestor;
use App\Domain\Analytics\StartKind;
use App\Domain\Analytics\StartParam;
use App\Models\User;
use App\Services\Admin\Marketing\Campaigns;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * T3 step 4 (docs/ANALYTICS_PLAN.md 4-qadam, A.1; design 2 and 4): which campaign, store link or friend brought a new
 * customer account. Called from both places a customer's users row is created: the Mini App sign-in
 * (AuthenticateTelegramUserAction) and the bot's contact share (TelegramMessageHandler::linkContact).
 *
 * Rules:
 * - Only what the server can trust: the `start_param` of Telegram's SIGNED initData at sign-in, or the payload of a
 *   bot /start (Telegram delivers it to our webhook). A `start_param` sent in a request body is never read here.
 * - First touch: one row per user (INSERT ... ON CONFLICT DO NOTHING), written only when the users row is created.
 *   Nothing here updates a row; an existing user opening a campaign link changes nothing in user_attributions.
 * - Source order for a new user: the signed param of the creating launch, else the unexpired pending row parked by
 *   the bot. The pending row is always consumed (deleted) when the account is created, and only the request whose
 *   DELETE removed it uses it (two sign-ins at once: one of them).
 * - A parked link is checked AGAIN when it is consumed, by the same rule as a signed one: its campaign must be
 *   switched on, started and not ended now, and its store (the link's own, or the campaign's) active and not
 *   deleted. A campaign of a store that is not active attributes nothing on either path.
 * - Only a plain customer (role customer, no store, not a RIZQIM team account) ever gets a row. Staff invites and a
 *   store's own bot never reach forNewUser with a param (the callers), and an invite or referral token is of a kind
 *   that resolves to nothing here (StartParam::attributable), so it is never kept as a campaign.
 * - An unknown, switched-off, not yet started or ended campaign, and an unknown or inactive store, attribute nothing,
 *   and nothing in any answer tells which.
 * - config analytics.attribution.enabled off (the default): forNewUser, park and the launch marker return on their
 *   first line: no query, no cache read or write. Only resolve() (navigation to a store's page: design section 1)
 *   still reads, and only for a launch that carries a campaign or store link.
 * - Never fails its caller: every write runs in a transaction of its own (a savepoint inside the caller's) and the
 *   failure is caught: it is reported and the sign-in or the bot reply goes on. A database error is reported as its
 *   SQLSTATE only (guarded()): the statement and its bindings (a Telegram id) never reach the log or Sentry.
 * - forNewUser and park must NOT be called inside an outer transaction: the row is meant to be written after the
 *   users row is committed (a sign-in must not wait on, or roll back with, statistics), and a later rollback of the
 *   caller would take the consumed pending row's attribution with it. resolve() may be called anywhere: inside a
 *   transaction its read runs in a savepoint, so a failed lookup never leaves the caller's transaction aborted.
 *
 * Cost: an existing user's sign-in without a campaign / store link costs nothing here (no query, no cache call). A
 * new customer's: a cached campaign lookup or a store lookup when the launch has a link (once here, once for the
 * login answer), one read of
 * pending_attributions (plus its DELETE and one read of stores when a row was parked), one INSERT. No raw SQL: the
 * query builder only (insertOrIgnore), no RETURNING.
 * Stateless (nothing is kept between calls: a campaign switched off is off for the next call).
 */
final class AttributionRecorder
{
    public static function enabled(): bool
    {
        return (bool) config('analytics.attribution.enabled');
    }

    /**
     * The campaign or store a link names, or null (not a campaign / store link, or one that is unknown or not live).
     * Flag-independent: the Mini App and the bot open the store's page with it. Never throws.
     */
    public function resolve(?StartParam $start): ?Touch
    {
        if ($start === null || !$start->attributable()) {
            return null;
        }

        // Inside somebody's transaction a failed statement would abort it (25P02) even though it is caught here
        return self::guarded(fn () => DB::transactionLevel() > 0 ? DB::transaction(fn () => $this->lookUp($start)) : $this->lookUp($start));
    }

    /**
     * Writes the first touch of a users row that was just created. $signed: the creating launch's SIGNED start_param
     * (null on the bot path and for a sign-in through a store's own bot). Returns the touch that was recorded (the
     * bot opens its store's page), or null.
     */
    public function forNewUser(User $user, string $telegramId, ?StartParam $signed, AttributionSource $source): ?Touch
    {
        if (!self::enabled() || EventIngestor::excluded($user)) {
            return null;
        }

        return self::guarded(fn () => DB::transaction(function () use ($user, $telegramId, $signed, $source): ?Touch {
            $now = CarbonImmutable::now('UTC')->startOfSecond();
            $touch = $this->resolve($signed);
            $firstSeen = $now;

            // The bot's parked link: consumed whatever happens next, used only when the launch itself carried none
            $pending = DB::table('pending_attributions')->where('telegram_id', $telegramId)->first();
            if ($pending !== null) {
                // Whoever's DELETE took the row uses it; a request that lost the race (0 rows) has no parked link
                $taken = DB::table('pending_attributions')->where('telegram_id', $telegramId)->delete() === 1;
                if ($taken && $touch === null && CarbonImmutable::parse((string) $pending->expires_at, 'UTC') > $now) {
                    $touch = $this->fromPending($pending);
                    $firstSeen = $touch !== null ? CarbonImmutable::parse((string) $pending->created_at, 'UTC') : $now;
                }
            }

            $referrerId = $user->referred_by !== null ? (int) $user->referred_by : null;
            $kind = match (true) {
                $touch?->campaignId !== null => StartKind::CAMPAIGN,
                $touch?->storeId !== null => StartKind::STORE,
                $referrerId !== null => StartKind::REFERRAL,
                default => null,
            };
            // Organic: the absence of a row
            if ($kind === null) {
                return null;
            }

            DB::table('user_attributions')->insertOrIgnore([
                'user_id' => (int) $user->getKey(),
                'campaign_id' => $touch?->campaignId,
                'store_id' => $touch?->storeId,
                'referrer_user_id' => $referrerId,
                'start_kind' => $kind->code(),
                'source' => $source->value,
                'first_seen_at' => $firstSeen->format('Y-m-d H:i:s'),
                'created_at' => $now->format('Y-m-d H:i:s'),
            ]);

            return $touch;
        }));
    }

    /**
     * Bot /start with a campaign or store link by a Telegram account that has no users row yet (the caller checks):
     * kept for analytics.attribution.pending_days. First touch here too: an unexpired row is left as it is, an
     * expired one is replaced.
     */
    public function park(string $telegramId, Touch $touch): void
    {
        if (!self::enabled() || $telegramId === '' || strlen($telegramId) > 32 || ($touch->campaignId === null && $touch->storeId === null)) {
            return;
        }

        self::guarded(fn () => DB::transaction(function () use ($telegramId, $touch): void {
            $now = CarbonImmutable::now('UTC')->startOfSecond();
            DB::table('pending_attributions')->where('telegram_id', $telegramId)->where('expires_at', '<', $now->format('Y-m-d H:i:s'))->delete();
            DB::table('pending_attributions')->insertOrIgnore([
                'telegram_id' => $telegramId,
                'campaign_id' => $touch->campaignId,
                'store_id' => $touch->storeId,
                'created_at' => $now->format('Y-m-d H:i:s'),
                'expires_at' => $now->addDays(max(1, (int) config('analytics.attribution.pending_days', 30)))->format('Y-m-d H:i:s'),
            ]);
        }));
    }

    /**
     * A sign-in's launch for the login answer (`data.start`): the kind of the SIGNED start_param and, for a store
     * link or a store's campaign, the store to open. Customers only; anyone else gets `none`. When attribution is on,
     * a resolved launch is also remembered for the session's app_open (LaunchMarker), and a campaign / store launch
     * that resolved to nothing forgets the marker an earlier launch left (its campaign would be claimed for this
     * one). A launch without a campaign or store link touches no cache at all. Never throws.
     *
     * @return array{kind: StartKind, store_uuid: string|null}
     */
    public function launch(User $user, ?StartParam $signed): array
    {
        if ($signed === null || EventIngestor::excluded($user)) {
            return ['kind' => StartKind::NONE, 'store_uuid' => null];
        }
        // No campaign or store link (every ordinary sign-in): nothing is read
        $touch = $this->resolve($signed);
        if (self::enabled() && in_array($signed->kind, [StartKind::CAMPAIGN, StartKind::STORE], true)) {
            $userId = (int) $user->getKey();
            self::guarded(fn () => $touch !== null ? LaunchMarker::put($userId, $touch) : LaunchMarker::forget($userId));
        }

        return ['kind' => $signed->kind, 'store_uuid' => $touch?->storeUuid];
    }

    private function lookUp(StartParam $start): ?Touch
    {
        if ($start->campaignCode !== null) {
            $campaign = Campaigns::activeByCode($start->campaignCode);

            return $campaign === null ? null : new Touch(StartKind::CAMPAIGN, $campaign['id'], $campaign['store_id'], $campaign['store_uuid']);
        }

        $store = DB::table('stores')->where('uuid', $start->storeUuid)->where('is_active', true)->whereNull('deleted_at')->first(['id', 'uuid']);

        return $store === null ? null : new Touch(StartKind::STORE, null, (int) $store->id, strtolower((string) $store->uuid));
    }

    /**
     * The parked row as a touch, checked again now (one indexed read): a campaign by its id (switched on, started,
     * not ended, and its store, when it has one, active), or the store by its id (active, not deleted). Anything else
     * is nothing, as on the signed path.
     */
    private function fromPending(object $pending): ?Touch
    {
        if ($pending->campaign_id !== null) {
            $campaign = Campaigns::liveById((int) $pending->campaign_id);

            return $campaign === null ? null : new Touch(StartKind::CAMPAIGN, $campaign['id'], $campaign['store_id'], $campaign['store_uuid']);
        }
        if ($pending->store_id === null) {
            return null;
        }
        $store = DB::table('stores')->where('id', (int) $pending->store_id)->where('is_active', true)->whereNull('deleted_at')->first(['id', 'uuid']);

        return $store === null ? null : new Touch(StartKind::STORE, null, (int) $store->id, strtolower((string) $store->uuid));
    }

    /**
     * $step, never throwing: a failure is reported and null comes back. A database error is reported as a plain
     * exception that names only its SQLSTATE: a QueryException's message carries the statement with its bindings
     * (the Telegram id of someone who is not even a user yet), and nothing chains to it.
     *
     * @template T
     *
     * @param  callable(): T  $step
     * @return T|null
     */
    private static function guarded(callable $step): mixed
    {
        try {
            return $step();
        } catch (\Throwable $e) {
            rescue(fn () => report($e instanceof QueryException
                ? new \RuntimeException('Attribution storage failed (SQLSTATE ' . preg_replace('/[^0-9A-Za-z]/', '', (string) $e->getCode()) . ').')
                : $e), null, false);

            return null;
        }
    }
}
