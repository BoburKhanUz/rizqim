<?php

namespace App\Actions\Auth;

use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\Attribution\AttributionSource;
use App\Domain\Analytics\StartParam;
use App\Models\User;
use App\Models\Store;
use App\Enums\UserRole;
use App\Services\Auth\InviteRefusedException;
use App\Services\Auth\InviteSeats;
use App\Services\Auth\PlatformAccountSignInException;
use App\Services\Auth\ReferralService;
use Illuminate\Support\Facades\DB;

class AuthenticateTelegramUserAction
{
    public function __construct(
        protected ReferralService $referrals
    ) {}

    /**
     * $store: the store the sign-in came through (a store bot, an active `store_<uuid>` link or the person's own
     * store); null on the global marketplace bot without one. It never attaches the customer to a store.
     *
     * $botStore: the store whose OWN bot token signed the initData. Its owner holds that token and can sign any
     * Telegram id, so such logins are limited to that store's own staff (audit S2: never a global customer account,
     * existing or new); anybody else gets null = refused. No invite is applied on such a sign-in either.
     *
     * P4-25: a superadmin / platform account never signs in here. When the Telegram id also holds a customer or store
     * account, that one signs in; when only the platform account holds it, nothing is created and the call throws.
     *
     * $signedStart (T3 step 4): the launch's start_param from Telegram's SIGNED initData, parsed. It is used for one
     * thing only, the first touch of a customer account created by this call (AttributionRecorder::forNewUser), and
     * never for an invite, a referral or the store context: those keep $startParam. An invite returns before it, an
     * existing account never reaches it, and a store's own bot ($botStore) is not trusted with it at all.
     *
     * $skipInvite: an invite in $startParam is left alone (the Mini App's second call after an InviteRefusedException).
     *
     * @throws PlatformAccountSignInException
     * @throws \App\Services\Auth\AccountBlockedException an invite claimed by someone blocked in that store
     * @throws InviteRefusedException an invite claimed by staff of another store (a live seat: InviteSeats), or by the
     *   store's own owner (409)
     */
    public function execute(array $telegramUser, ?Store $store, ?string $startParam = null, ?Store $botStore = null, ?StartParam $signedStart = null, bool $skipInvite = false): ?User
    {
        $telegramId = (string) $telegramUser['id'];

        // 1. Check if user is clicking an Invite Link (start_param = telegram_invite_token)
        // ($skipInvite: the launch's invite was refused, the person signs in as who they are)
        // Review of S1/S2: never on initData a store's OWN bot token signed. That store's owner holds the token and
        // can sign any Telegram id: an invite applied on it would bind a person who never opened the link and release
        // their stale seats in other stores. Invites are accepted on the platform bot (this call, or its /start)
        if ($startParam && !$skipInvite && !$botStore) {
            $tokenWithoutPrefix = str_replace('invite_', '', $startParam);
            // Storeless invites would match the person's global account via "store_id IS NULL" below
            $invitedEmployee = User::where(function ($q) use ($startParam, $tokenWithoutPrefix) {
                $q->where('telegram_invite_token', $startParam)
                  ->orWhere('telegram_invite_token', $tokenWithoutPrefix);
            })
                ->whereNotNull('store_id')
                // Review W3 S#2: a blocked placeholder's invite is no invite
                ->whereNull('blocked_at')
                ->first();

            if ($invitedEmployee) {
                return $this->acceptInvite($invitedEmployee, $telegramId, $telegramUser);
            }
        }

        // 2. Fallback to normal login (never changes a stored role; staff roles come from invites or `user:assign-role`)
        // Fetch the user globally by telegram_id, prioritizing staff roles. P4-25: platform accounts are not candidates
        $user = User::where('telegram_id', $telegramId)
            ->whereNull('platform_role')
            ->whereNotIn('role', [UserRole::SUPER_ADMIN->value, UserRole::PLATFORM->value])
            // Audit S2: the store's owner holds its bot token and can sign ANY Telegram id, so such a sign-in only ever
            // returns that store's own staff: never a global (customer) account, whose token would open every store
            ->when($botStore, fn ($query) => $query->where('store_id', $botStore->id)->where('role', '!=', UserRole::CUSTOMER->value))
            ->orderByRaw("CASE
                WHEN role = 'owner' THEN 2
                WHEN role = 'manager' THEN 3
                WHEN role = 'courier' THEN 4
                WHEN role IN ('cashier', 'waiter', 'cook', 'hostess') THEN 4
                ELSE 5 END")
            ->first();

        if (!$user) {
            // A store's own bot signs in nobody but its staff: no customer account is returned or created through it,
            // and the answer does not tell what else holds this id (403 in the controller)
            if ($botStore) {
                return null;
            }

            $holders = User::where('telegram_id', $telegramId)->get(['id', 'role', 'platform_role', 'platform_roles']);

            // Only a superadmin / platform account holds this id: they use the control center, no token and no new account
            if ($holders->isNotEmpty() && $holders->every(fn (User $holder) => $holder->isPlatformAccount())) {
                throw new PlatformAccountSignInException();
            }
        }

        if ($user) {
            // Phase 9 (C0-S3): a sign-in that read the row before its erasure committed must not write the name back:
            // the write names only a row that is not erased (an erased row has no telegram_id, so none is found later)
            // Only when Telegram says something new: this runs on every opening of the Mini App, and a write of the row
            // tells every open screen of the person's store to read again
            $user->fill([
                'name' => ($telegramUser['first_name'] ?? 'Mijoz') . (isset($telegramUser['last_name']) ? ' ' . $telegramUser['last_name'] : ''),
                'telegram_username' => $telegramUser['username'] ?? null,
                'telegram_photo_url' => $telegramUser['photo_url'] ?? null,
            ]);
            if ($user->isDirty()) {
                User::query()->whereKey($user->id)->whereNull('erased_at')->update($user->getDirty() + ['updated_at' => now()]);
                $user->refresh();
            }
        } else {
            $user = new User([
                'telegram_id' => $telegramId,
                'store_id' => null, // Customers are global, they don't belong to a specific store
                'name' => ($telegramUser['first_name'] ?? 'Mijoz') . (isset($telegramUser['last_name']) ? ' ' . $telegramUser['last_name'] : ''),
                'telegram_username' => $telegramUser['username'] ?? null,
                'telegram_photo_url' => $telegramUser['photo_url'] ?? null,
                'role' => UserRole::CUSTOMER,
            ]);
            // Referral is set once, at registration: start_param first, then the referrer parked by the bot's /start
            // (always consumed here, so a stale entry can never be applied later). Not mass assignable on purpose.
            $user->referred_by = $this->referrals->referrerIdFromParam($startParam, $telegramId);
            $user->save();
            $this->referrals->applyPendingReferral($user, $telegramId);

            // T3 step 4: the new customer's first touch (campaign, store link, friend). Does nothing while
            // analytics.attribution.enabled is off, and never fails the sign-in (its own savepoint, rescued).
            // (a store's own bot never gets here: it creates no account)
            app(AttributionRecorder::class)->forNewUser($user, $telegramId, $signedStart, AttributionSource::MINIAPP);
        }

        // Phase 9 (C0-S3): what an erased account of this Telegram id left behind (a debt, a cash ban, promo uses)
        // comes back to the account that signs in with it; Telegram proved the id just now, no phone is proved here.
        // Never on a store's own bot (its owner can sign any id). One indexed read; nothing while no marker key is set
        if (!$botStore) {
            app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($user, null, $telegramId);
        }

        return $user;
    }

    /**
     * Applies an invite for the Telegram user who opened it: one transaction, so the refusal, the release of the
     * person's stale seats in other stores (InviteSeats::release, audited) and the new seat happen together or not
     * at all.
     *
     * @param  array<string, mixed>  $telegramUser
     *
     * @throws \App\Services\Auth\AccountBlockedException
     * @throws InviteRefusedException
     */
    private function acceptInvite(User $invitedEmployee, string $telegramId, array $telegramUser): User
    {
        return DB::transaction(function () use ($invitedEmployee, $telegramId, $telegramUser) {
            // Someone blocked in this store gets neither a fresh account nor a new role through an invite; the
            // invite stays for the person it was meant for (403 account_blocked)
            $blockedHere = User::where('store_id', $invitedEmployee->store_id)
                ->where('telegram_id', $telegramId)
                ->where('id', '!=', $invitedEmployee->id)
                ->whereNotNull('blocked_at')
                ->exists();
            if ($blockedHere) {
                throw new \App\Services\Auth\AccountBlockedException();
            }

            // Audit S1: an invite never takes this Telegram id away from a live account in another store (it used to
            // unlink it: one tap on a foreign link locked an owner out) and never changes an owner's role: 409
            if ($refusal = InviteRefusedException::for($invitedEmployee, $telegramId)) {
                throw $refusal;
            }
            // Seats nobody can use or take the person out of (a deleted or switched-off store, blocked there) go
            app(InviteSeats::class)->release($invitedEmployee, $telegramId);

            // Check if this telegram_id is already bound to this store
            $alreadyExists = User::where('store_id', $invitedEmployee->store_id)
                ->where('telegram_id', $telegramId)
                ->where('id', '!=', $invitedEmployee->id)
                ->first();

            if ($alreadyExists) {
                // Update existing user with new role, branch, and name, and clean up/delete the dummy/temp
                // employee row (its keshbek moves to the account first: User::mergeInviteInto)
                $invitedEmployee->mergeInviteInto($alreadyExists, [
                    'role' => $invitedEmployee->role,
                    'branch_id' => $invitedEmployee->branch_id,
                    'name' => $invitedEmployee->name,
                    'telegram_username' => $telegramUser['username'] ?? null,
                    'telegram_photo_url' => $telegramUser['photo_url'] ?? null,
                ]);

                return $alreadyExists;
            }

            // Link this telegram account to the invited employee
            $invitedEmployee->update([
                'telegram_id' => $telegramId,
                'telegram_username' => $telegramUser['username'] ?? null,
                'telegram_photo_url' => $telegramUser['photo_url'] ?? null,
                'telegram_invite_token' => null, // Invalidate token after single use
            ]);

            return $invitedEmployee;
        });
    }
}
