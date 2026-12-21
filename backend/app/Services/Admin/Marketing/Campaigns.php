<?php

namespace App\Services\Admin\Marketing;

use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\StartParam;
use App\Domain\Landing\LandingVisits;
use App\Enums\CampaignChannel;
use App\Enums\CampaignStatusFilter;
use App\Models\Campaign;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * T3 step 4 (docs/ANALYTICS_PLAN.md 4.2, A.3): Marketing -> Kampaniyalar. A campaign is a link RIZQIM (store_id NULL)
 * or a store (step 21, StoreCampaigns) shows somewhere; who registered through it is counted from user_attributions.
 *
 * - `code` (^[a-z0-9_]{3,32}$, unique) and `store_id` never change once the campaign exists: a printed QR code and
 *   the rows already attributed carry them. A campaign is never deleted: it is switched off or given an end.
 * - Live = switched on, started and not ended. Only a live campaign attributes (activeByCode); the others resolve to
 *   nothing, exactly as an unknown code does. A store's campaign also needs its store active and not deleted: while
 *   the store is off, its campaigns attribute nothing (and open nothing).
 * - activeByCode is what the sign-in and the bot call: one cache read (60 s per code, also for an unknown one), on a
 *   miss one indexed query. Every write here forgets the code's entry once the change is committed (DB::afterCommit:
 *   forgotten earlier, a concurrent reader would cache the old row again for a minute), and a store that is switched
 *   off, on or deleted forgets its campaigns' entries the same way (forgetStore, from the Store model), so both take
 *   effect at once on this cache store. liveById is the same rule without the cache, for a parked link.
 * - Codes of the shape `r<letters and digits>_...` are the stores' namespace (generateCode): RIZQIM's own campaign
 *   cannot be typed into it, and a store's typed code there must carry that store's own prefix (422 `code_reserved`).
 * - campaigns.id is a 4-byte integer: find() answers null for anything beyond it instead of asking the database.
 * - No personal data: counts only. `collecting` (lists and cards) tells the screens whether attribution is switched
 *   on (config analytics.attribution.enabled); while it is off the counts stay 0 and the links still work.
 */
class Campaigns
{
    public const STATUSES = ['active' => 'Faol', 'scheduled' => 'Rejalashtirilgan', 'ended' => 'Tugagan', 'inactive' => "O'chirilgan"];

    private const CACHE_SECONDS = 60;

    /** Public: the stores' code namespace, `r<store id in base 36>_...` (generateCode) */
    public const STORE_CODE = '/^r[0-9a-z]+_/';

    /** The biggest campaigns.id (increments(): a 4-byte integer) */
    public const MAX_ID = 2147483647;

    /**
     * The live campaign of a code, or null. `store_uuid` only for a campaign of a store that is active now.
     *
     * @return array{id: int, store_id: int|null, store_uuid: string|null}|null
     */
    public static function activeByCode(string $code): ?array
    {
        $code = strtolower($code);
        if (preg_match(StartParam::CAMPAIGN_CODE, $code) !== 1) {
            return null;
        }

        // An unknown code is remembered too: a flood of made-up codes costs one query a minute each
        return self::live(Cache::remember(self::cacheKey($code), self::CACHE_SECONDS, fn (): array => self::entry(self::switchedOn()->where('campaigns.code', $code))));
    }

    /**
     * The same answer by the campaign's id, read now (no cache): what a parked link is checked against when it is
     * consumed (AttributionRecorder). One indexed read.
     *
     * @return array{id: int, store_id: int|null, store_uuid: string|null}|null
     */
    public static function liveById(int $id): ?array
    {
        return $id < 1 || $id > self::MAX_ID ? null : self::live(self::entry(self::switchedOn()->where('campaigns.id', $id)));
    }

    public static function forgetCached(string $code): void
    {
        Cache::forget(self::cacheKey($code));
    }

    /**
     * A store was switched off, on or deleted: its campaigns' entries are forgotten once that is committed, so the
     * change reaches the links at once. One read of the (store_id) index; a store has at most a few hundred campaigns.
     */
    public static function forgetStore(int $storeId): void
    {
        // Rescued: it runs after the store's own save has committed and must never turn that save into an error
        DB::afterCommit(fn () => rescue(function () use ($storeId): void {
            foreach (DB::table('campaigns')->where('store_id', $storeId)->pluck('code') as $code) {
                self::forgetCached((string) $code);
            }
        }));
    }

    private static function switchedOn(): \Illuminate\Database\Query\Builder
    {
        return DB::table('campaigns')
            ->leftJoin('stores', 'stores.id', '=', 'campaigns.store_id')
            ->where('campaigns.is_active', true)
            ->select(['campaigns.id', 'campaigns.store_id', 'campaigns.starts_at', 'campaigns.ends_at', 'stores.uuid as store_uuid', 'stores.is_active as store_active', 'stores.deleted_at as store_deleted_at']);
    }

    /**
     * What is kept of the row (and cached): [] for no switched-on campaign.
     *
     * @return array{id?: int, store_id?: int|null, store_uuid?: string|null, starts_at?: int, ends_at?: int|null}
     */
    private static function entry(\Illuminate\Database\Query\Builder $query): array
    {
        $row = $query->first();
        if ($row === null) {
            return [];
        }

        return [
            'id' => (int) $row->id,
            'store_id' => $row->store_id !== null ? (int) $row->store_id : null,
            'store_uuid' => $row->store_uuid !== null && $row->store_active && $row->store_deleted_at === null ? strtolower((string) $row->store_uuid) : null,
            'starts_at' => (int) strtotime($row->starts_at . ' UTC'),
            'ends_at' => $row->ends_at !== null ? (int) strtotime($row->ends_at . ' UTC') : null,
        ];
    }

    /**
     * The entry when it attributes now: started, not ended, and (a store's campaign) its store active.
     *
     * @param  array{id?: int, store_id?: int|null, store_uuid?: string|null, starts_at?: int, ends_at?: int|null}  $entry
     * @return array{id: int, store_id: int|null, store_uuid: string|null}|null
     */
    private static function live(array $entry): ?array
    {
        $now = now()->getTimestamp();
        if (!isset($entry['id'], $entry['starts_at']) || $entry['starts_at'] > $now || (($entry['ends_at'] ?? null) !== null && $now >= $entry['ends_at'])) {
            return null;
        }
        $storeId = $entry['store_id'] ?? null;
        $storeUuid = $entry['store_uuid'] ?? null;
        // A campaign of a store that is switched off or deleted attributes nothing, like the store's own link
        if ($storeId !== null && $storeUuid === null) {
            return null;
        }

        return ['id' => $entry['id'], 'store_id' => $storeId, 'store_uuid' => $storeUuid];
    }

    /** The campaign of an id from a request, or null; an id beyond the column is no campaign (never a query error) */
    public function find(int $id): ?Campaign
    {
        return $id < 1 || $id > self::MAX_ID ? null : Campaign::query()->find($id);
    }

    private static function cacheKey(string $code): string
    {
        return 'analytics:campaign:' . $code;
    }

    /**
     * @param  array{search?: string|null, status?: string|null, channel?: string|null, store_id?: int|null}  $filters
     * @return LengthAwarePaginator<int, Campaign>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $now = now();
        $query = Campaign::query()->with('store:id,name');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . addcslashes(mb_strtolower($search), '%_\\') . '%';
            $query->where(fn (Builder $q) => $q->where('code', 'like', $like)->orWhereRaw('lower(name) like ?', [$like]));
        }
        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }
        if (($filters['channel'] ?? null) !== null) {
            $query->where('channel', $filters['channel']);
        }
        match (CampaignStatusFilter::tryFrom((string) ($filters['status'] ?? '')) ?? CampaignStatusFilter::ALL) {
            // Live now, or switched on and still ahead
            CampaignStatusFilter::ACTIVE => $query->where('is_active', true)->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now)),
            CampaignStatusFilter::INACTIVE => $query->where(fn (Builder $q) => $q->where('is_active', false)->orWhere(fn (Builder $q) => $q->whereNotNull('ends_at')->where('ends_at', '<=', $now))),
            CampaignStatusFilter::ALL => null,
        };

        return $query->orderByDesc('id')->paginate($perPage);
    }

    /**
     * @param  iterable<Campaign>  $campaigns
     * @return list<array<string, mixed>>
     */
    public function rows(iterable $campaigns): array
    {
        $campaigns = collect($campaigns);
        $signups = $this->signups($campaigns->pluck('id')->map(fn ($id) => (int) $id)->all());
        $now = now();

        return $campaigns->map(fn (Campaign $campaign) => $this->present($campaign, $signups[(int) $campaign->id] ?? 0, $now))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Campaign $campaign, int $signups, ?CarbonInterface $now = null): array
    {
        $status = $this->status($campaign, $now ?? now());
        $campaign->loadMissing('store:id,name');

        return [
            'id' => (int) $campaign->id,
            'uuid' => (string) $campaign->uuid,
            'code' => (string) $campaign->code,
            'name' => (string) $campaign->name,
            'channel' => $campaign->channel->value,
            'channel_label' => $campaign->channel->label(),
            'store' => $campaign->store ? ['id' => (int) $campaign->store->id, 'name' => (string) $campaign->store->name] : null,
            'starts_at' => MarketingTime::iso($campaign->starts_at),
            'ends_at' => MarketingTime::iso($campaign->ends_at),
            'is_active' => (bool) $campaign->is_active,
            'status' => $status,
            'status_label' => self::STATUSES[$status],
            'cost' => $campaign->cost === null ? null : Money::of($campaign->cost)->toString(),
            'notes' => $campaign->notes,
            'links' => app(CampaignLinks::class)->forCampaign($campaign),
            'signups' => $signups,
            'created_at' => MarketingTime::iso($campaign->created_at),
            'updated_at' => MarketingTime::iso($campaign->updated_at),
        ];
    }

    /**
     * The campaign's card: the row and its counts. `signups`: accounts whose first touch is this campaign;
     * `with_phone`: those of them that have a phone number on the account now; `pending`: Telegram accounts that
     * opened the bot link and have not registered yet (unexpired). Counts only, no person.
     *
     * @return array<string, mixed>
     */
    public function card(Campaign $campaign): array
    {
        $id = (int) $campaign->id;
        $signups = DB::table('user_attributions')->where('campaign_id', $id)->count();
        $withPhone = DB::table('user_attributions')
            ->join('users', 'users.id', '=', 'user_attributions.user_id')
            ->where('user_attributions.campaign_id', $id)
            ->whereNotNull('users.phone')
            ->count();
        $pending = DB::table('pending_attributions')->where('campaign_id', $id)->where('expires_at', '>', now())->count();

        return $this->present($campaign, $signups) + [
            'counts' => ['signups' => $signups, 'with_phone' => $withPhone, 'pending' => $pending],
            'collecting' => AttributionRecorder::enabled(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  name, channel, and optionally code, store_id, starts_at, ends_at, cost, notes
     *
     * @throws MarketingException code_taken, code_reserved, invalid_schedule
     */
    public function create(array $data, ?User $creator): Campaign
    {
        $storeId = isset($data['store_id']) ? (int) $data['store_id'] : null;
        $typed = isset($data['code']) && $data['code'] !== '' ? strtolower((string) $data['code']) : null;
        // The stores' namespace: never RIZQIM's own campaign, and a store's only under that store's own prefix
        if ($typed !== null && preg_match(self::STORE_CODE, $typed) === 1 && ($storeId === null || !str_starts_with($typed, self::storePrefix($storeId)))) {
            throw new MarketingException("`r...` bilan boshlanadigan kodlar restoran kampaniyalari uchun: boshqa kod kiriting yoki bo'sh qoldiring.", 'code_reserved');
        }
        // T4 step 17: the landing counter's own bucket for a day's values past its limit (LandingVisits::OTHER) — a
        // campaign with this code would be shown the bucket's page views as its own
        if ($typed === LandingVisits::OTHER) {
            throw new MarketingException('`' . LandingVisits::OTHER . "` kodi band (sayt hisobotidagi «boshqalar» qatori): boshqa kod kiriting yoki bo'sh qoldiring.", 'code_reserved');
        }
        $startsAt = $data['starts_at'] ?? now();
        $this->assertSchedule($startsAt, $data['ends_at'] ?? null);

        $attributes = [
            'name' => (string) $data['name'],
            'channel' => $data['channel'] instanceof CampaignChannel ? $data['channel'] : CampaignChannel::from((string) $data['channel']),
            'store_id' => $storeId,
            'starts_at' => $startsAt,
            'ends_at' => $data['ends_at'] ?? null,
            'is_active' => true,
            'cost' => $data['cost'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $creator?->id,
        ];

        // A typed code is taken or not; a generated one is tried again (five random characters: a clash is rare)
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $code = $typed ?? self::generateCode($storeId);
            try {
                // A savepoint: a unique violation must not abort the caller's transaction
                $campaign = DB::transaction(fn () => Campaign::create($attributes + ['code' => $code]));
                DB::afterCommit(fn () => self::forgetCached($code));

                return $campaign;
            } catch (UniqueConstraintViolationException $e) {
                if ($typed !== null) {
                    throw new MarketingException('Bunday kodli kampaniya allaqachon bor.', 'code_taken');
                }
            }
        }

        throw new MarketingException("Kampaniya kodi yaratilmadi, qayta urinib ko'ring.", 'code_taken', 409);
    }

    /**
     * Changes what may change: name, channel, starts_at, ends_at, cost, notes, is_active. Never the code or the store.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MarketingException invalid_schedule
     */
    public function update(Campaign $campaign, array $data): Campaign
    {
        $data = array_intersect_key($data, array_flip(['name', 'channel', 'starts_at', 'ends_at', 'cost', 'notes', 'is_active']));
        $this->assertSchedule($data['starts_at'] ?? $campaign->starts_at, array_key_exists('ends_at', $data) ? $data['ends_at'] : $campaign->ends_at);
        if (array_key_exists('starts_at', $data) && $data['starts_at'] === null) {
            unset($data['starts_at']);
        }

        $campaign->fill($data)->save();
        $code = (string) $campaign->code;
        DB::afterCommit(fn () => self::forgetCached($code));

        return $campaign;
    }

    /**
     * What the audit entry keeps (before and after).
     *
     * @return array<string, mixed>
     */
    public function snapshot(Campaign $campaign): array
    {
        return [
            // "campaign", not "code": the audit redactor hides a key called code
            'campaign' => (string) $campaign->code,
            'name' => (string) $campaign->name,
            'channel' => $campaign->channel->value,
            'store_id' => $campaign->store_id,
            'starts_at' => MarketingTime::iso($campaign->starts_at),
            'ends_at' => MarketingTime::iso($campaign->ends_at),
            'is_active' => (bool) $campaign->is_active,
            'cost' => $campaign->cost === null ? null : Money::of($campaign->cost)->toString(),
            'notes' => $campaign->notes,
        ];
    }

    /** active (live now), scheduled (switched on, not started), ended (its end passed), inactive (switched off) */
    public function status(Campaign $campaign, CarbonInterface $now): string
    {
        return match (true) {
            !$campaign->is_active => 'inactive',
            $campaign->ends_at !== null && $campaign->ends_at <= $now => 'ended',
            $campaign->starts_at > $now => 'scheduled',
            default => 'active',
        };
    }

    /**
     * Accounts attributed to each campaign (one grouped read of the (campaign_id, created_at) index).
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public function signups(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('user_attributions')->whereIn('campaign_id', $ids)->groupBy('campaign_id')
            ->selectRaw('campaign_id, count(*) as signups')->pluck('signups', 'campaign_id')
            ->mapWithKeys(fn ($count, $id) => [(int) $id => (int) $count])->all();
    }

    /**
     * A code nobody typed: `k_<8 random>` for RIZQIM's, `r<store id in base 36>_<5 random>` for a store's (so a
     * store's codes are recognisable and can never be typed over by a store).
     */
    public static function generateCode(?int $storeId): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $random = fn (int $length): string => implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, $length)));

        return $storeId === null ? 'k_' . $random(8) : self::storePrefix($storeId) . $random(5);
    }

    /** `r<store id in base 36>_`: what every code of that store starts with */
    public static function storePrefix(int $storeId): string
    {
        return 'r' . base_convert((string) $storeId, 10, 36) . '_';
    }

    private function assertSchedule(mixed $startsAt, mixed $endsAt): void
    {
        if ($startsAt !== null && $endsAt !== null && Carbon::parse($endsAt)->lte(Carbon::parse($startsAt))) {
            throw new MarketingException("Tugash vaqti boshlanish vaqtidan keyin bo'lishi kerak.", 'invalid_schedule');
        }
    }
}
