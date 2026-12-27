<?php

namespace App\Domain\Account\Deletion;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Models\KeshbekTransfer;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Admin\Customers\KeshbekHistory;
use App\Support\Money;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9, C0-S3 (owner decision; plan 3.1): what outlives an erased account, so that deleting the account and
 * signing up again does not wash it out — a debt (a negative keshbek balance), a ban from paying cash
 * (config/orders.php cash_pickup_ban) and the uses of promo codes limited per customer.
 *
 * A marker (erased_account_markers) is found by either of two keyed hashes (HMAC-SHA256 under
 * account_deletion.marker_key): of the phone the erased account had PROVED, and of its Telegram id — a Mini App
 * customer who comes back with the same Telegram account and never proves a phone finds it too. Neither the number
 * nor the id is in it in plain. A phone that was only typed is nobody's proof and is not hashed: whoever proves it
 * later must not inherit a stranger's debt. An account with neither key leaves no marker. Each hash is unique: a key
 * names one marker.
 *
 * - leaveFor(): at the erasure, inside its transaction, before the phone and the Telegram id are cleared.
 * - leaveForMovedProof(): "not mine" / "I cannot reach Telegram" in the customer app: the account that held the phone
 *   lives on without its proof, and the new account on that phone must not be a clean one. Its running ban and its
 *   promo uses are left under the phone's hash, its debt is not: that stays on the living account.
 * - applyTo(): the one lookup, by a phone, a Telegram id or both, when a customer account has just proved them (the
 *   integrator calls it from the Telegram sign-in and from every phone proof: SMS code, shared contact, phone
 *   change). What happens to each marker a key finds (apply()):
 *   · nobody holds it (or its account is itself erased): it is bound to this account; its debt moves from the erased
 *     users row to the account with a KeshbekTransfer (`debt_carried`) — the same amount leaves one row and reaches
 *     the other, so the keshbek reconciliation does not move — and the marker forgets the erased row;
 *   · it lives on ANOTHER live account (review M3: the same person came back first by the phone in the app and then
 *     by Telegram in the Mini App, two accounts): the key that was proved now goes to a row of this account's own,
 *     with the same ban, promo uses and expiry and no debt (the debt was carried once, to the first account; joining
 *     the two accounts is the sign-in's business). The other account keeps its row — a key that moves strips nobody
 *     (second review) — if need be without a key, until the row expires. The rows that come from one marker share
 *     an origin (origin_id): an account holds at most one of them;
 *   · it is already this account's: nothing.
 * - cashBanApplies() / promoUses(): what the checkout asks next to Order::cashPickupBanApplies and the promo code's
 *   own per-customer count (the integrator's two lines).
 *
 * Promo uses (third review) are remembered BY THE ACCOUNT THAT MADE THEM: promo_ids is
 * {"u<users.id of that row>": {"<promo code id>": uses}}. That account is erased, or lives on without the phone's
 * proof (leaveForMovedProof); a marker that comes back to it says nothing new of its own uses (promoUses()). A marker
 * is split, copied, folded into the marker of the next erasure and found again by the other key; whatever road a use
 * took to an account, and however many rows tell of it, it is the use of one account and is counted once (the largest
 * count told of that account).
 *
 * - purgeExpired(): the daily job. A marker that holds only a ban ends with the ban; one with a debt or promo uses
 *   after account_deletion.marker_months (12 for both keys, owner decision; the lawyer confirms). A debt nobody came
 *   back for is written off then, with a record (writeOff): the nameless row must not stay a debtor for ever.
 * - clear(): support takes a key off (a phone number that has a new holder; a person who settled with support),
 *   through the artisan command account-deletion:clear-marker, with an audit entry. An account that had come by
 *   that key ALONE loses the ban and the promo uses and what still stands of the debt it was handed (standing()).
 *
 * The key (ACCOUNT_DELETION_MARKER_KEY) is NEVER ROTATED: a marker does not say which key made it, so under a new
 * key no old marker is found again (debts and bans orphaned, silently). If it ever leaks, treat the hashes as
 * pseudonyms of phones and Telegram ids and decide with the lawyer; do not swap the value.
 *
 * Locks: the account's users row first, then the markers in id order, then the erased rows that carry a debt. The
 * eraser holds the account's row when it calls leaveFor(), so the two cannot deadlock on one account.
 *
 * Platform rows: no store, no tenant. The reads of orders name every store's rows (TenantRls::asApp).
 */
final class ErasedAccountMarkers
{
    public const TABLE = 'erased_account_markers';

    /** keshbek_transfers.reason: a debt moved from an erased users row to the account that proved the same phone */
    public const REASON_DEBT_CARRIED = 'debt_carried';

    /** keshbek_transfers.reason: a debt on an erased users row that nobody will come back for (no receiver; negative) */
    public const REASON_DEBT_WRITTEN_OFF = 'debt_written_off';

    /** erased_account_markers.applied_by: the key(s) the account a row is bound to came by */
    public const BY_PHONE = 'phone';

    public const BY_TELEGRAM = 'telegram';

    public const BY_BOTH = 'both';

    /** The shortest key app:check-production lets a deployed environment start with */
    public const MIN_KEY_LENGTH = 32;

    /** More keshbek movements than this on one account since a carry: clear() does not judge the debt (takes nothing) */
    private const HISTORY_LIMIT = 2000;

    public function keyConfigured(): bool
    {
        return $this->key() !== '';
    }

    /**
     * The marker's key for a phone: lowercase hex HMAC-SHA256 of the number's digits.
     *
     * @throws MarkerKeyMissing
     */
    public function hmac(string $phone): string
    {
        return $this->keyed((string) preg_replace('/\D+/', '', $phone));
    }

    /**
     * The marker's key for a Telegram id. The prefix keeps it apart from a phone of the same digits.
     *
     * @throws MarkerKeyMissing
     */
    public function telegramHmac(int|string $telegramId): string
    {
        return $this->keyed('tg:' . trim((string) $telegramId));
    }

    /**
     * At the erasure of $locked (its row read under its lock, the phone and the Telegram id still on it): takes in
     * the earlier markers of its keys (apply) and writes the account's marker when there is anything to carry. What
     * markers applied to this account still carried (a ban, promo uses from an earlier deletion) is carried on in
     * the new one.
     *
     * $keptPhoneHash: the hash of the phone whose proof the account had when it asked for its deletion, or lost
     * during the wait (account_deletion_requests.phone_hmac). It stands in when the row proves no phone now, so that
     * "not mine" answered during the wait does not cost the marker its key. Whoever holds that key meanwhile keeps
     * its own row and gives the key up, as with any key that moves (apply), and gets the debt at its next proof.
     *
     * @throws MarkerKeyMissing when something must be carried and the key is not set
     */
    public function leaveFor(User $locked, ?string $keptPhoneHash = null): void
    {
        $userId = (int) $locked->getKey();
        $now = now();
        $phone = AccountDeletion::hasProvedPhone($locked) ? (string) $locked->phone : '';
        $telegramId = trim((string) $locked->telegram_id);
        $hasPhoneKey = $phone !== '' || $keptPhoneHash !== null;
        $phoneHash = $telegramHash = null;
        if ($this->keyConfigured()) {
            // The earlier markers of this account's keys come to it first, exactly as applyTo() would have brought
            // them (it may never have been called: no key that day, a session that outlived the proof). They are
            // then bound to this account and folded into its own marker below, which takes the keys
            $phoneHash = $phone !== '' ? $this->hmac($phone) : $keptPhoneHash;
            $telegramHash = $telegramId !== '' ? $this->telegramHmac($telegramId) : null;
            $this->freeExpired($phoneHash, $telegramHash);
            $this->apply($userId, $phoneHash, $telegramHash);
        }
        $carried = DB::table(self::TABLE)->where('applied_user_id', $userId)->orderBy('id')->lockForUpdate()->get();

        $balance = Money::of((string) DB::table('users')->where('id', $userId)->value('balance'));
        $debt = $balance->isNegative() ? $balance->abs() : Money::zero();
        [$banUntil, $promos] = $this->memory($userId, $carried, $now);

        $nothing = $debt->isZero() && $banUntil === null && $promos === [];
        $ids = $carried->pluck('id')->all();
        if ($nothing || (!$hasPhoneKey && $telegramId === '')) {
            // Nothing to carry: the markers bound to this account have no use left. No key to find a new marker by:
            // those that have a key of their own keep what they hold and wait under it, unbound, for it to come
            // back; a row with no key (its keys went on to other accounts, which have their copies) could never be
            // found again and is deleted (third review: unbound it broke the table's key check, every day)
            $keyed = $nothing ? [] : $carried->filter(fn (object $marker) => $marker->phone_hmac !== null || $marker->telegram_hmac !== null)->pluck('id')->all();
            if ($keyed !== []) {
                DB::table(self::TABLE)->whereIn('id', $keyed)->update(['applied_user_id' => null, 'applied_at' => null, 'applied_by' => null, 'carried' => '0.00', 'balance_after' => null, 'updated_at' => $now]);
            }
            if (array_diff($ids, $keyed) !== []) {
                DB::table(self::TABLE)->whereIn('id', array_diff($ids, $keyed))->delete();
            }

            return;
        }

        if (!$this->keyConfigured()) {
            throw new MarkerKeyMissing();
        }

        // What the markers bound to this account held is in the new one (their debts were moved when they were
        // applied); they go first: one of them may hold a key the new one takes
        if ($ids !== []) {
            DB::table(self::TABLE)->whereIn('id', $ids)->delete();
        }
        DB::table(self::TABLE)->insert([
            'phone_hmac' => $phoneHash,
            'telegram_hmac' => $telegramHash,
            'debt' => $debt->toString(),
            // The erased row keeps the debt (the reconciliation counts it there) until one of the keys comes back
            'debt_user_id' => $debt->isZero() ? null : $userId,
            'cash_ban_until' => $banUntil,
            'promo_ids' => self::encode($promos),
            'expires_at' => $debt->isZero() && $promos === [] ? $banUntil : $now->copy()->addMonths($this->months()),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * $locked (its row read under its lock, inside the caller's transaction) has just given the proof of $phone up to
     * a new, empty account: somebody proved the phone by SMS and answered "not mine", or could not reach the
     * account's Telegram. The account lives on, so everything of its own stays with it, its debt too: a number the
     * operator gave to somebody else must not hand them a stranger's debt. What must not be shed by one tap is left
     * under the phone's hash for whoever proves the phone next (applyTo() binds it to the new account): the cash ban
     * that runs now, to its own end, and the uses of promo codes limited per customer. What earlier markers under
     * that phone held comes to this account first, as at an erasure (leaveFor): it was the holder of the proof.
     *
     * A stranger who is wrongly refused by it is support's case, as after an erasure: account-deletion:clear-marker.
     * Without the key nothing is left, and the new account is a clean one, as before this rule.
     */
    public function leaveForMovedProof(User $locked, string $phone): void
    {
        if (!$this->keyConfigured() || preg_match('/\d/', $phone) !== 1) {
            return;
        }
        $userId = (int) $locked->getKey();
        $now = now();
        $hash = $this->hmac($phone);
        $this->freeExpired($hash, null);
        $this->apply($userId, $hash, null);
        [$banUntil, $promos] = $this->memory($userId, DB::table(self::TABLE)->where('applied_user_id', $userId)->orderBy('id')->lockForUpdate()->get(), $now);
        if ($banUntil === null && $promos === []) {
            return;
        }

        // The account keeps its rows; the one that had the phone's key gives it up, for a key names one marker. The
        // new row is an origin of its own: it holds more than the row it takes the key from
        DB::table(self::TABLE)->where('phone_hmac', $hash)->update(['phone_hmac' => null, 'updated_at' => $now]);
        DB::table(self::TABLE)->insert([
            'phone_hmac' => $hash,
            'debt' => '0.00',
            'cash_ban_until' => $banUntil,
            'promo_ids' => self::encode($promos),
            'expires_at' => $promos === [] ? $banUntil : $now->copy()->addMonths($this->months()),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * What the account must not shed: until when it is banned from paying cash, and the uses of promo codes limited
     * per customer, by the account that made them. Its own are its own; what the live markers bound to it ($carried)
     * tell of earlier accounts stays theirs (third review: one real use is one use however many rows tell of it).
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $carried
     * @return array{0: Carbon|null, 1: array<string, array<int, int>>}
     */
    private function memory(int $userId, \Illuminate\Support\Collection $carried, Carbon $now): array
    {
        $banUntil = $this->banUntil($userId, $now);
        $own = $this->ownPromoUses($userId);
        $promos = $own === [] ? [] : ["u{$userId}" => $own];
        foreach ($carried as $marker) {
            if (Carbon::parse($marker->expires_at)->lessThanOrEqualTo($now)) {
                continue;
            }
            $markerBan = $marker->cash_ban_until !== null ? Carbon::parse($marker->cash_ban_until) : null;
            if ($markerBan !== null && $markerBan->greaterThan($now) && ($banUntil === null || $markerBan->greaterThan($banUntil))) {
                $banUntil = $markerBan;
            }
            $promos = self::merged($promos, self::decode($marker->promo_ids));
        }
        ksort($promos);

        return [$banUntil, $promos];
    }

    /**
     * The one lookup. $account has just proved $phone (an SMS code, a contact shared in Telegram, a phone change)
     * and/or signed in as the Telegram account $telegramId (verified initData): what the markers of that phone or
     * that Telegram account hold returns to it (the class comment says how). Pass what was proved in THIS request,
     * either or both; a number the person only typed must not be passed.
     *
     * Safe to call on every sign-in and twice in one: one indexed read when there is nothing to do, and a second
     * call finds everything already this account's. A staff account is not a customer and gets nothing (it applies
     * once the person is a customer again, at their next sign-in); without the key nothing is looked up.
     *
     * The row is read again once it is locked: an account erased since $account was read holds nobody, and a debt or
     * a key bound to it would be lost to the person who comes back.
     */
    public function applyTo(User $account, ?string $phone = null, int|string|null $telegramId = null): void
    {
        if (!$this->keyConfigured() || AccountDeletion::isStaffAccount($account) || $account->getAttribute('erased_at') !== null) {
            return;
        }
        $phoneHash = $phone !== null && preg_match('/\d/', $phone) === 1 ? $this->hmac($phone) : null;
        $telegramHash = $telegramId !== null && trim((string) $telegramId) !== '' ? $this->telegramHmac($telegramId) : null;
        if ($phoneHash === null && $telegramHash === null) {
            return;
        }
        $accountId = (int) $account->getKey();
        $settled = true;
        foreach ($this->matching($phoneHash, $telegramHash)->get(['applied_user_id', 'debt_user_id', 'applied_by', 'phone_hmac', 'telegram_hmac']) as $marker) {
            $settled = $settled && (int) $marker->applied_user_id === $accountId && $marker->debt_user_id === null
                && $marker->applied_by === self::cameBy($marker->applied_by, $marker->phone_hmac === $phoneHash && $phoneHash !== null, $marker->telegram_hmac === $telegramHash && $telegramHash !== null);
        }
        if ($settled) {
            return;
        }

        DB::transaction(function () use ($accountId, $phoneHash, $telegramHash) {
            $locked = User::query()->whereKey($accountId)->lockForUpdate()->first();
            if ($locked === null || $locked->getAttribute('erased_at') !== null || AccountDeletion::isStaffAccount($locked)) {
                return;
            }
            $this->apply($accountId, $phoneHash, $telegramHash);
        });
    }

    /**
     * Support takes one key off its marker (the artisan command account-deletion:clear-marker): a phone number the
     * operator gave to somebody else, or a person who settled with support. Null when no marker has the key.
     *
     * - The key is taken off; the marker lives on under its other key, and with none left it is deleted. A debt it
     *   still pointed at on the erased row is written off then, with a record.
     * - When the marker is bound to a live account THAT CAME BY THIS KEY AND NO OTHER (applied_by), that account is
     *   the wrong person in support's judgement, and what it received is undone: the binding is lifted (the ban and
     *   the promo uses no longer apply to it) and what STILL STANDS of the debt the marker carried onto its balance
     *   is taken off with a record (`debt_written_off`). Still standing (standing()): the carried amount less every
     *   keshbek the account received since (a repayment goes against the carried debt first), and never more than
     *   the account owes now — a debt of the account's own (a later clawback) is not the carried one and stays.
     *   When the keshbek records since the carry do not add up to the balance, nothing is taken off and the result
     *   says so (`records_unclear`): less, never more. What the account repaid is NOT handed back as keshbek; the
     *   result says how much that is, for support to settle by hand.
     * - An account that came by BOTH keys is the erased person themselves (a stranger has the phone, not the
     *   Telegram account too): only the key goes, the row stays theirs under the other key, with the debt, the ban
     *   and the promo uses. An account that came by the marker's OTHER key keeps everything as well.
     *
     * @return array{marker_id: int, key: string, marker_deleted: bool, debt_written_off: string, applied_user_id: int|null, lifted_from_user_id: int|null, debt_carried: string, debt_taken_off: string, already_repaid: string, records_unclear: bool}|null
     *
     * @throws MarkerKeyMissing
     */
    public function clear(?string $phone, int|string|null $telegramId): ?array
    {
        $byPhone = $phone !== null && preg_match('/\d/', $phone) === 1;
        $column = $byPhone ? 'phone_hmac' : 'telegram_hmac';
        $key = $byPhone ? self::BY_PHONE : self::BY_TELEGRAM;
        $hash = $byPhone ? $this->hmac((string) $phone) : $this->telegramHmac((string) $telegramId);

        return DB::transaction(function () use ($column, $hash, $key) {
            $found = DB::table(self::TABLE)->where($column, $hash)->first(['id', 'applied_user_id']);
            if ($found === null) {
                return null;
            }
            // The usual order: the account's users row, then the marker
            $boundTo = $found->applied_user_id !== null ? (int) $found->applied_user_id : null;
            $account = $boundTo !== null ? DB::table('users')->where('id', $boundTo)->lockForUpdate()->first(['id', 'balance', 'erased_at']) : null;
            $marker = DB::table(self::TABLE)->where('id', $found->id)->where($column, $hash)->lockForUpdate()->first();
            if ($marker === null || ($marker->applied_user_id !== null ? (int) $marker->applied_user_id : null) !== $boundTo) {
                throw new \RuntimeException('The marker changed while it was being cleared: run the command again.');
            }

            $zero = Money::zero();
            [$carried, $takenOff, $writtenOff, $liftedFrom, $unclear] = [Money::of((string) $marker->carried), $zero, $zero, null, false];
            $values = [$column => null, 'updated_at' => now()];
            $live = $account !== null && $account->erased_at === null;
            if ($live && $marker->applied_by === self::BY_BOTH) {
                // The erased person themselves: the row stays theirs, by the other key
                $values += ['applied_by' => $key === self::BY_PHONE ? self::BY_TELEGRAM : self::BY_PHONE];
            } elseif ($live && $marker->applied_by === $key) {
                $liftedFrom = $boundTo;
                $takenOff = $this->standing($marker, (int) $boundTo, Money::of((string) $account->balance));
                [$unclear, $takenOff] = [$takenOff === null, $takenOff ?? $zero];
                if ($takenOff->isPositive()) {
                    // A numeric string keeps the amount exact; Laravel accepts it although the stub says float|int
                    DB::table('users')->where('id', $boundTo)->increment('balance', $takenOff->toString()); // @phpstan-ignore argument.type
                    KeshbekTransfer::create(['from_user_id' => $boundTo, 'to_user_id' => null, 'amount' => $takenOff->negated()->toString(), 'reason' => self::REASON_DEBT_WRITTEN_OFF]);
                }
                $values += ['applied_user_id' => null, 'applied_at' => null, 'applied_by' => null, 'carried' => '0.00', 'balance_after' => null];
            }

            $other = $key === self::BY_PHONE ? $marker->telegram_hmac : $marker->phone_hmac;
            $stays = $other !== null || ($liftedFrom === null && $boundTo !== null);
            if ($stays) {
                // Under its other key, or (no key left) bound to the account that came by the other key earlier
                DB::table(self::TABLE)->where('id', $marker->id)->update($values);
            } else {
                if ($marker->debt_user_id !== null) {
                    $writtenOff = $this->writeOff((int) $marker->debt_user_id);
                }
                DB::table(self::TABLE)->where('id', $marker->id)->delete();
            }

            return [
                'marker_id' => (int) $marker->id, 'key' => $key, 'marker_deleted' => !$stays,
                'debt_written_off' => $writtenOff->toString(), 'applied_user_id' => $boundTo, 'lifted_from_user_id' => $liftedFrom,
                'debt_carried' => $carried->toString(), 'debt_taken_off' => $takenOff->toString(),
                'already_repaid' => $liftedFrom !== null && !$unclear ? $carried->minus($takenOff)->toString() : '0.00',
                'records_unclear' => $unclear,
            ];
        });
    }

    /**
     * How much of the debt $marker carried onto the live account $accountId still stands on its balance — what
     * clear() may take off. Null when the records cannot tell (the caller then takes nothing off).
     *
     * There is no keshbek ledger: the movements are read back from where they were booked (KeshbekHistory, the same
     * reading the customer card shows), plus the write-offs of this class. Since the carry (applied_at):
     * - the balance the carry left (balance_after) plus every recorded movement must be the balance now; if it is
     *   not, something moved the balance without a record (an edit by hand) and nothing can be said: null;
     * - every keshbek the account received went into the carried debt first: standing = carried − received, not
     *   below zero. A minus of the account's own (keshbek spent, a bonus taken back) is its own debt, not this one;
     * - and never more than the account owes now.
     */
    private function standing(object $marker, int $accountId, Money $balance): ?Money
    {
        $carried = Money::of((string) $marker->carried);
        $owed = $balance->isNegative() ? $balance->abs() : Money::zero();
        if (!$carried->isPositive() || $owed->isZero()) {
            return Money::zero();
        }
        $account = User::query()->find($accountId);
        if ($marker->balance_after === null || $marker->applied_at === null || $account === null) {
            return null;
        }
        $since = Carbon::parse($marker->applied_at);
        $history = TenantRls::asApp(fn () => app(KeshbekHistory::class)->for($account, self::HISTORY_LIMIT));
        if (count($history['entries']) >= self::HISTORY_LIMIT) {
            return null;
        }
        [$net, $received] = [Money::zero(), Money::zero()];
        foreach ($history['entries'] as $entry) {
            if ($entry['at'] === null || Carbon::parse($entry['at'])->lessThan($since)) {
                continue;
            }
            $amount = Money::of($entry['amount']);
            $net = $net->plus($amount);
            $received = $amount->isPositive() ? $received->plus($amount) : $received;
        }
        // The carries themselves are in balance_after, not movements since; a debt another marker's clearing took
        // off this account has no receiver and is not in the history
        $carries = (string) KeshbekTransfer::query()->where('to_user_id', $accountId)->where('reason', self::REASON_DEBT_CARRIED)->where('created_at', '>=', $since)->sum('amount');
        $takenOff = (string) KeshbekTransfer::query()->where('from_user_id', $accountId)->whereNull('to_user_id')->where('reason', self::REASON_DEBT_WRITTEN_OFF)->where('created_at', '>=', $since)->sum('amount');
        $net = $net->minus(Money::of($carries))->minus(Money::of($takenOff));
        if (!Money::of((string) $marker->balance_after)->plus($net)->equals($balance)) {
            return null;
        }
        $standing = $carried->isGreaterThan($received) ? $carried->minus($received) : Money::zero();

        return $standing->isGreaterThan($owed) ? $owed : $standing;
    }

    /**
     * What stops a deployed environment from starting (app:check-production): without the key every account with a
     * debt, a cash ban or a once-per-customer promo use fails its erasure every day, and nothing says so but a log.
     *
     * @return list<string>
     */
    public function productionProblems(): array
    {
        $length = strlen($this->key());
        if ($length === 0) {
            return ["ACCOUNT_DELETION_MARKER_KEY o'rnatilmagan — hisobni o'chirishda qarz, naqd taqiqi va promokod belgisi yozilmaydi va bunday hisoblar o'chirilmay qoladi. Bir marta yarating (openssl rand -base64 48), backend/.env ga yozing va KEYIN HECH QACHON O'ZGARTIRMANG (eski belgilar topilmay qoladi)."];
        }
        if ($length < self::MIN_KEY_LENGTH) {
            return ['ACCOUNT_DELETION_MARKER_KEY juda qisqa (' . $length . ' belgi) — kamida ' . self::MIN_KEY_LENGTH . ' belgili tasodifiy qator bo\'lsin (openssl rand -base64 48). Belgilar hali yozilmagan bo\'lsagina almashtiring.'];
        }

        return [];
    }

    /** Live markers that one of the two hashes names */
    private function matching(?string $phoneHash, ?string $telegramHash): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::TABLE)->where('expires_at', '>', now())->where(function ($query) use ($phoneHash, $telegramHash) {
            if ($phoneHash !== null) {
                $query->orWhere('phone_hmac', $phoneHash);
            }
            if ($telegramHash !== null) {
                $query->orWhere('telegram_hmac', $telegramHash);
            }
        });
    }

    /**
     * Brings to $accountId what every live marker one of its keys names holds. The caller holds the account's users
     * row lock, inside a transaction. Afterwards every such key names a row bound to this account, and the account
     * holds at most one row of each origin (the rows split from one marker are one person's memory).
     *
     * Per marker, by who holds it:
     * - this account: nothing (the key it came by is noted);
     * - nobody, or an erased row: the whole row comes to this account, its debt with it — or, when the account
     *   already holds a row of the same origin, only its keys do (the debt still comes);
     * - another live account: that account KEEPS its row with the ban and the promo uses (second review: a key that
     *   moves strips nobody) and only gives the proved key up, left without a key if it was the last (the row then
     *   lives on that account until it expires). This account gets the key on a row of its own: the one of the same
     *   origin it holds already, else a new one with the same ban, promo uses and expiry and no debt.
     */
    private function apply(int $accountId, ?string $phoneHash, ?string $telegramHash): void
    {
        if ($phoneHash === null && $telegramHash === null) {
            return;
        }
        $now = now();
        foreach ($this->matching($phoneHash, $telegramHash)->orderBy('id')->lockForUpdate()->get() as $marker) {
            $boundTo = $marker->applied_user_id !== null ? (int) $marker->applied_user_id : null;
            $byPhone = $phoneHash !== null && $marker->phone_hmac === $phoneHash;
            $byTelegram = $telegramHash !== null && $marker->telegram_hmac === $telegramHash;
            if ($boundTo === $accountId) {
                $cameBy = self::cameBy($marker->applied_by, $byPhone, $byTelegram);
                if ($cameBy !== $marker->applied_by) {
                    DB::table(self::TABLE)->where('id', $marker->id)->update(['applied_by' => $cameBy, 'updated_at' => $now]);
                }

                continue;
            }

            $origin = (int) ($marker->origin_id ?? $marker->id);
            $own = DB::table(self::TABLE)->where('applied_user_id', $accountId)->where('expires_at', '>', $now)
                ->where(fn ($query) => $query->where('origin_id', $origin)->orWhere('id', $origin))->orderBy('id')->lockForUpdate()->first();
            $elsewhere = $boundTo !== null && DB::table('users')->where('id', $boundTo)->whereNull('erased_at')->exists();
            $proved = array_filter(['phone_hmac' => $byPhone ? $marker->phone_hmac : null, 'telegram_hmac' => $byTelegram ? $marker->telegram_hmac : null]);

            if (!$elsewhere && $own === null) {
                // The whole row comes over
                $carried = $marker->debt_user_id !== null && (int) $marker->debt_user_id !== $accountId ? $this->carryDebt((int) $marker->debt_user_id, $accountId) : Money::zero();
                DB::table(self::TABLE)->where('id', $marker->id)->update([
                    'applied_user_id' => $accountId, 'applied_at' => $now, 'applied_by' => self::cameBy(null, $byPhone, $byTelegram),
                    'carried' => $carried->toString(), 'balance_after' => $carried->isPositive() ? DB::table('users')->where('id', $accountId)->value('balance') : null,
                    'debt' => '0.00', 'debt_user_id' => null, 'updated_at' => $now,
                ]);
                $this->noteLaterCarry($accountId, (int) $marker->id, $carried);

                continue;
            }

            // The proved keys leave the marker first (a key names one row), then land on this account's row
            $keeps = ['phone_hmac' => $byPhone ? null : $marker->phone_hmac, 'telegram_hmac' => $byTelegram ? null : $marker->telegram_hmac];
            $carried = Money::zero();
            if ($elsewhere) {
                DB::table(self::TABLE)->where('id', $marker->id)->update($keeps + ['updated_at' => $now]);
            } else {
                // Nobody's (or an erased row's) and this account has its origin already: its debt comes, its keys
                // come, and the row has nothing left to say
                $carried = $marker->debt_user_id !== null && (int) $marker->debt_user_id !== $accountId ? $this->carryDebt((int) $marker->debt_user_id, $accountId) : Money::zero();
                if ($keeps['phone_hmac'] === null && $keeps['telegram_hmac'] === null) {
                    DB::table(self::TABLE)->where('id', $marker->id)->delete();
                } else {
                    DB::table(self::TABLE)->where('id', $marker->id)->update($keeps + ['applied_user_id' => null, 'applied_at' => null, 'applied_by' => null, 'carried' => '0.00', 'debt' => '0.00', 'debt_user_id' => null, 'updated_at' => $now]);
                }
            }

            if ($own !== null) {
                // A debt that comes onto a row which carried one already: both are this row's carried debt, counted
                // from the first carry (balance_after as if this one had been there too)
                $after = $own->balance_after !== null ? Money::of((string) $own->balance_after)->minus($carried)->toString() : null;
                DB::table(self::TABLE)->where('id', $own->id)->update($proved + [
                    'applied_by' => self::cameBy($own->applied_by, $byPhone, $byTelegram),
                    'promo_ids' => self::encode(self::merged(self::decode($own->promo_ids), self::decode($marker->promo_ids))),
                    'carried' => Money::of((string) $own->carried)->plus($carried)->toString(),
                    'balance_after' => $after ?? ($carried->isPositive() ? DB::table('users')->where('id', $accountId)->value('balance') : null),
                    'applied_at' => $own->balance_after === null && $carried->isPositive() ? $now : $own->applied_at,
                    'updated_at' => $now,
                ]);
                $this->noteLaterCarry($accountId, (int) $own->id, $carried);
            } else {
                DB::table(self::TABLE)->insert($proved + [
                    'phone_hmac' => null, 'telegram_hmac' => null, 'origin_id' => $origin,
                    'debt' => '0.00', 'debt_user_id' => null, 'carried' => '0.00',
                    'cash_ban_until' => $marker->cash_ban_until, 'promo_ids' => $marker->promo_ids, 'expires_at' => $marker->expires_at,
                    'applied_user_id' => $accountId, 'applied_at' => $now, 'applied_by' => self::cameBy(null, $byPhone, $byTelegram),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * A debt of $amount has just been carried onto $accountId by the row $exceptId: the other rows that carried a
     * debt onto the same account count their balance from before it (clear() adds the recorded movements to
     * balance_after, and a carry is not one of them).
     */
    private function noteLaterCarry(int $accountId, int $exceptId, Money $amount): void
    {
        if (!$amount->isPositive()) {
            return;
        }
        // A numeric string keeps the amount exact; Laravel accepts it although the stub says float|int
        DB::table(self::TABLE)->where('applied_user_id', $accountId)->where('id', '<>', $exceptId)->whereNotNull('balance_after')
            ->decrement('balance_after', $amount->toString()); // @phpstan-ignore argument.type
    }

    /** By which key(s) an account came to a row: what was noted before, plus what is proved now */
    private static function cameBy(?string $before, bool $byPhone, bool $byTelegram): ?string
    {
        $phone = $byPhone || in_array($before, [self::BY_PHONE, self::BY_BOTH], true);
        $telegram = $byTelegram || in_array($before, [self::BY_TELEGRAM, self::BY_BOTH], true);

        return $phone && $telegram ? self::BY_BOTH : ($phone ? self::BY_PHONE : ($telegram ? self::BY_TELEGRAM : null));
    }

    /** The account is under a cash ban carried over from an erased account of the same phone or Telegram account */
    public function cashBanApplies(int $userId): bool
    {
        return DB::table(self::TABLE)->where('applied_user_id', $userId)->where('cash_ban_until', '>', now())->where('expires_at', '>', now())->exists();
    }

    /**
     * How many times an earlier account of the same person had used the promo code (added to the account's own count).
     * What a marker tells of this account itself (it lost the phone's proof and took it back, H9) is in that count.
     */
    public function promoUses(int $userId, int $promoCodeId): int
    {
        // A use belongs to the account that made it: counted once, however many rows tell of it
        $told = [];
        foreach (DB::table(self::TABLE)->where('applied_user_id', $userId)->where('expires_at', '>', now())->whereNotNull('promo_ids')->pluck('promo_ids') as $json) {
            $told = self::merged($told, self::decode($json));
        }
        unset($told["u{$userId}"]);

        return (int) array_sum(array_map(fn (array $uses) => $uses[$promoCodeId] ?? 0, $told));
    }

    /**
     * The daily purge: markers whose time is over. A debt one of them still pointed at (nobody came back for it in
     * the marker's whole life) is written off first, with a record: without the marker nothing could ever carry it,
     * and the nameless row would stay a debtor in every report for ever.
     *
     * @return array{purged: int, debts_written_off: int}
     */
    public function purgeExpired(): array
    {
        $done = ['purged' => 0, 'debts_written_off' => 0];
        foreach (DB::table(self::TABLE)->where('expires_at', '<=', now())->orderBy('id')->pluck('id') as $id) {
            $writtenOff = $this->purge((int) $id);
            $done['purged'] += $writtenOff !== null ? 1 : 0;
            $done['debts_written_off'] += $writtenOff?->isPositive() ? 1 : 0;
        }

        return $done;
    }

    /** One marker past its time; the debt written off with it, or null when the marker is gone or not past its time */
    private function purge(int $id): ?Money
    {
        return DB::transaction(function () use ($id) {
            $marker = DB::table(self::TABLE)->where('id', $id)->where('expires_at', '<=', now())->lockForUpdate()->first();
            if ($marker === null) {
                return null;
            }
            $writtenOff = $marker->debt_user_id !== null ? $this->writeOff((int) $marker->debt_user_id) : Money::zero();
            DB::table(self::TABLE)->where('id', $id)->delete();

            return $writtenOff;
        });
    }

    /** A key about to be written may still be on a marker past its time that the night's purge has not reached */
    private function freeExpired(?string $phoneHash, ?string $telegramHash): void
    {
        foreach (array_filter(['phone_hmac' => $phoneHash, 'telegram_hmac' => $telegramHash]) as $column => $hash) {
            foreach (DB::table(self::TABLE)->where($column, $hash)->where('expires_at', '<=', now())->pluck('id') as $id) {
                $this->purge((int) $id);
            }
        }
    }

    /**
     * The debt on the ERASED users row $userId goes to zero with a record (`debt_written_off`, no receiver, the
     * negative balance as the amount); returns what was written off (positive). A row that is not erased, or owes
     * nothing, is left alone. The caller is inside a transaction.
     */
    private function writeOff(int $userId): Money
    {
        $row = DB::table('users')->where('id', $userId)->lockForUpdate()->first(['balance', 'erased_at']);
        $balance = Money::of((string) ($row->balance ?? '0'));
        if ($row === null || $row->erased_at === null || !$balance->isNegative()) {
            return Money::zero();
        }
        DB::table('users')->where('id', $userId)->update(['balance' => '0.00']);
        KeshbekTransfer::create(['from_user_id' => $userId, 'to_user_id' => null, 'amount' => $balance->toString(), 'reason' => self::REASON_DEBT_WRITTEN_OFF]);

        return $balance->abs();
    }

    /**
     * The debt of the erased row $sourceId moves to $accountId: the balance as it is now (a later clawback included),
     * with a transfer record. Both rows locked; a row that owes nothing any more moves nothing.
     */
    private function carryDebt(int $sourceId, int $accountId): Money
    {
        DB::table('users')->where('id', $sourceId)->lockForUpdate()->first();
        $balance = Money::of((string) DB::table('users')->where('id', $sourceId)->value('balance'));
        if (!$balance->isNegative()) {
            return Money::zero();
        }

        DB::table('users')->where('id', $sourceId)->update(['balance' => '0.00']);
        // A numeric string keeps the amount exact; Laravel accepts it although the stub says float|int
        DB::table('users')->where('id', $accountId)->increment('balance', $balance->toString()); // @phpstan-ignore argument.type
        KeshbekTransfer::create([
            'from_user_id' => $sourceId,
            'to_user_id' => $accountId,
            'amount' => $balance->toString(),
            'reason' => self::REASON_DEBT_CARRIED,
        ]);

        return $balance->abs();
    }

    /**
     * When the account's cash ban ends by itself (Order::cashPickupBanApplies's rule, read forward): null when it is
     * not banned now. The ban holds while `threshold` no-show cash pickups lie within `window_days`; it ends when the
     * oldest of the newest `threshold` leaves the window. Without a window the ban never ends: it lasts as long as
     * the marker does.
     */
    private function banUntil(int $userId, Carbon $now): ?Carbon
    {
        $threshold = (int) config('orders.cash_pickup_ban.threshold', 1);
        if ($threshold < 1) {
            return null;
        }
        $windowDays = (int) config('orders.cash_pickup_ban.window_days', 30);

        // The customer's failed pickups at every store: the login role's read
        $newest = TenantRls::asApp(fn () => DB::table('orders')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->where('order_type', 'pickup')
            ->where('payment_method', 'cash')
            ->where('status', OrderStatus::CANCELED->value)
            ->where('cancel_reason', CancelReason::NO_SHOW->value)
            ->when($windowDays > 0, fn ($query) => $query->where('created_at', '>=', $now->copy()->subDays($windowDays)))
            ->orderByDesc('created_at')->limit($threshold)->pluck('created_at'));
        if ($newest->count() < $threshold) {
            return null;
        }
        if ($windowDays <= 0) {
            return $now->copy()->addMonths($this->months());
        }
        $until = Carbon::parse((string) $newest->last())->addDays($windowDays);

        return $until->greaterThan($now) ? $until : null;
    }

    /**
     * The account's own uses of promo codes limited per customer (PromoCode::redemptions' rule), at every store.
     *
     * @return array<int, int> promo code id => uses
     */
    private function ownPromoUses(int $userId): array
    {
        $rows = TenantRls::asApp(fn () => DB::table('orders')
            ->join('promo_codes', 'promo_codes.id', '=', 'orders.promo_code_id')
            ->where('orders.user_id', $userId)
            ->whereNull('orders.deleted_at')
            ->whereNotNull('promo_codes.per_user_limit')
            ->whereNotIn('orders.status', PromoCode::RELEASED_ORDER_STATUSES)
            ->groupBy('orders.promo_code_id')
            ->selectRaw('orders.promo_code_id AS id, COUNT(*) AS uses')->get());

        $uses = [];
        foreach ($rows as $row) {
            $uses[(int) $row->id] = (int) $row->uses;
        }

        return $uses;
    }

    /**
     * promo_ids as it is stored: the uses of promo codes limited per customer, by the erased account that made them.
     *
     * @return array<string, array<int, int>> "u<users.id>" => promo code id => uses
     */
    private static function decode(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : null;
        $told = [];
        foreach (is_array($decoded) ? $decoded : [] as $madeBy => $uses) {
            foreach (is_array($uses) ? $uses : [] as $promoId => $count) {
                if (is_numeric($promoId) && is_numeric($count) && (int) $count > 0) {
                    $told[(string) $madeBy][(int) $promoId] = (int) $count;
                }
            }
        }

        return $told;
    }

    /**
     * Two tellings of the same uses as one: per erased account and promo code the larger count, never the sum.
     *
     * @param  array<string, array<int, int>>  $one
     * @param  array<string, array<int, int>>  $other
     * @return array<string, array<int, int>>
     */
    private static function merged(array $one, array $other): array
    {
        foreach ($other as $madeBy => $uses) {
            foreach ($uses as $promoId => $count) {
                $one[$madeBy][$promoId] = max($one[$madeBy][$promoId] ?? 0, $count);
            }
        }

        return $one;
    }

    /**
     * @param  array<string, array<int, int>>  $told
     */
    private static function encode(array $told): ?string
    {
        return $told === [] ? null : (string) json_encode($told);
    }

    /**
     * @throws MarkerKeyMissing
     */
    private function keyed(string $value): string
    {
        $key = $this->key();
        if ($key === '') {
            throw new MarkerKeyMissing();
        }

        return hash_hmac('sha256', $value, $key);
    }

    private function key(): string
    {
        $key = config('account_deletion.marker_key');

        return is_string($key) ? trim($key) : '';
    }

    private function months(): int
    {
        return max(1, (int) config('account_deletion.marker_months', 12));
    }
}
