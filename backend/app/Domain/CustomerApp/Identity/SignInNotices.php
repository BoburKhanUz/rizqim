<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\User;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\TokenService;
use App\Services\Push\PushContent;
use App\Services\Push\PushSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Phase 9, C0-S1 (plan 3.1, H4): after "this account is mine" on a new device the account's Telegram (when it has
 * one) and its other app installs are told, with "Bu men emas". That answer ends every app session of the account
 * and forgets every install: everybody, the holder too, signs in by SMS again and passes the confirmation. There is
 * no lock on the account. The Mini App's token (Telegram) is not an app session and stays.
 */
class SignInNotices
{
    public function __construct(
        protected BotMessages $bot,
        protected PushSender $push,
        protected TokenService $tokens,
        protected KnownDevices $known,
    ) {}

    /**
     * @param  bool  $approved the holder approved this very sign-in in the Telegram bot: the notice is still sent and
     *                         can still be answered, but its install is not in question meanwhile
     */
    public function record(User $user, Device $device, DeviceInfo $info, bool $approved = false): SignInNotice
    {
        $notice = SignInNotice::create([
            'public_id' => Tokens::publicId(),
            'user_id' => $user->id,
            'device_id' => $device->id,
            // As the bot names it: the install's own words, cut down to what is safe to show (DeviceInfo::label)
            'device_name' => $info->safeName(),
            'platform' => $info->safePlatform(),
            'created_at' => now(),
            'answer' => $approved ? SignInNotice::APPROVED : null,
        ]);

        if (AccountLinkingService::hasTelegram($user)) {
            $this->bot->sendAfterResponse(
                (string) $user->telegram_id,
                BotMessages::newDevice($info, $notice->created_at),
                [[['text' => BotMessages::NOT_ME, 'callback_data' => 'nme:' . $notice->public_id]]],
                function (int $messageId) use ($notice): void {
                    SignInNotice::whereKey($notice->id)->update(['telegram_message_id' => $messageId]);
                },
            );
        }

        $this->pushToOtherInstalls($user, $device, $notice, $info);

        return $notice;
    }

    /**
     * The newest unanswered notice of the account that the caller's install may answer: one about a sign-in later
     * than its own. A notice is a question to whoever held the account before that sign-in; an install that came
     * with it or after it (a second install of whoever has the SMS codes) neither sees nor answers it.
     *
     * @param  Device|null  $caller the app install of the session; null is a session of the account's Telegram
     *                              (the Mini App), which may answer any
     */
    public function current(User $user, ?Device $caller): ?SignInNotice
    {
        $since = $caller ? $this->known->knownSince($user, $caller) : null;
        if ($caller && $since === null) {
            return null;
        }

        return $this->unanswered($user)
            ->when($caller !== null, fn ($query) => $query->where('created_at', '>', $since)
                ->where(fn ($query) => $query->whereNull('device_id')->orWhere('device_id', '!=', $caller->id)))
            ->latest('id')
            ->first();
    }

    /**
     * @throws IdentityRefusal 404 not_found (another account's, about the caller's own install, about a sign-in
     *                         that is not later than the caller's own, or none), 409 already_answered
     */
    public function answer(User $user, ?Device $caller, string $publicId, string $answer): void
    {
        $notice = SignInNotice::where('public_id', $publicId)->where('user_id', $user->id)->first();
        $since = $caller ? $this->known->knownSince($user, $caller) : null;

        if (!$notice || ($caller && ($since === null || !$notice->created_at->greaterThan($since)
            || ($notice->device_id !== null && (int) $notice->device_id === (int) $caller->id)))) {
            throw new IdentityRefusal('not_found', 404);
        }

        // An install that is itself still in question (the notice about its own sign-in has no answer) vouches for
        // nobody: its "me" for another install would be the newcomer answering for its own second device. "Not me"
        // stays open to it. A sign-in the holder approved in the bot is not in question (SignInNotice::APPROVED); one
        // entered by an SMS code alone is, until an older install, the Mini App or the notice's expiry settles it
        if ($caller && $answer === SignInNotice::ME && $this->unanswered($user)->where('device_id', $caller->id)->whereNull('answer')->exists()) {
            throw new IdentityRefusal('not_found', 404);
        }

        if (!$this->close($notice, $answer)) {
            throw new IdentityRefusal('already_answered', 409);
        }
    }

    /**
     * The bot's "Bu men emas" under a notice: counts once, from the account's own Telegram id. False: nothing changed.
     */
    public function pressNotMe(string $publicId, int|string|null $fromId): bool
    {
        $notice = SignInNotice::where('public_id', $publicId)->first();
        $user = $notice ? User::find($notice->user_id) : null;

        if (!$notice || !$user || $fromId === null || !AccountLinkingService::hasTelegram($user)
            || !hash_equals((string) $user->telegram_id, (string) $fromId)) {
            return false;
        }

        // Also after a "me" given in the app: the holder's Telegram is the stronger voice (whoever said "me" may have
        // been the newcomer's helper, or a wrong tap). Never the other way round: nothing turns "not me" into "me"
        return $this->close($notice, SignInNotice::NOT_ME, overMe: true);
    }

    public function prune(): int
    {
        return SignInNotice::where('created_at', '<', now()->subDays(max(1, (int) config('customer_app.sign_in_notice.keep_days', 30))))->delete();
    }

    /**
     * Answers the notice once (two answers at the same moment: one counts). `not_me`: every app session ends.
     */
    private function close(SignInNotice $notice, string $answer, bool $overMe = false): bool
    {
        return DB::transaction(function () use ($notice, $answer, $overMe) {
            $claimed = SignInNotice::whereKey($notice->id)
                ->where(fn ($query) => $query->whereNull('answered_at')->when($overMe, fn ($query) => $query->orWhere('answer', SignInNotice::ME)))
                ->update(['answered_at' => now(), 'answer' => $answer]);
            if (!$claimed) {
                return false;
            }

            if ($answer === SignInNotice::NOT_ME && ($user = User::find($notice->user_id))) {
                $this->tokens->revokeAppSessions($user, ownDoing: true);
                $this->known->forgetAll($user);
                BotCode::holderRefused((int) $user->id);
            }

            return true;
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<SignInNotice>
     */
    private function unanswered(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return SignInNotice::where('user_id', $user->id)->whereNull('answered_at')
            ->where('created_at', '>=', now()->subDays(max(1, (int) config('customer_app.sign_in_notice.keep_days', 30))));
    }

    private function pushToOtherInstalls(User $user, Device $device, SignInNotice $notice, DeviceInfo $info): void
    {
        if (!$this->push->isConfigured()) {
            return;
        }

        $others = Device::where('user_id', $user->id)->where('type', DeviceType::CUSTOMER_MOBILE->value)->active()
            ->whereNotNull('push_token')->whereKeyNot($device->id)->limit(20)->get();
        if ($others->isEmpty()) {
            return;
        }

        $content = new PushContent('Yangi qurilmadan kirildi', $info->label() . ". Bu siz bo'lmasangiz, ilovani oching.", [
            'type' => 'new_device_sign_in',
            'notice_id' => $notice->public_id,
        ]);

        // After the response: the sign-in does not wait for FCM
        \Illuminate\Support\defer(function () use ($others, $content): void {
            foreach ($others as $other) {
                try {
                    $this->push->send($other, $content);
                } catch (\Throwable $e) {
                    Log::warning('A new-device push could not be sent: ' . $e::class);
                }
            }
        })->always();
    }
}
