<?php

namespace App\Domain\CustomerApp\Identity;

use App\Models\User;
use App\Services\Auth\AccountLinkingService;
use App\Support\RedisAway\StandIn;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Phase 9, C0-S1 (plan 3.1, H3): a sign-in on a new device, or a phone change, that the account's holder confirms
 * in Telegram by picking the number the app shows out of three.
 *
 * A request is bound to one account, phone and install. The app holds its `approval_token` (256 random bits; only
 * the SHA-256 is kept) and asks for the state with it; the bot buttons carry the request's separate public id, which
 * opens nothing. A button counts once, only while the request is pending and only from the account's own Telegram id.
 *
 * Limits, none of which the app can tell from its answer: an account is sent approval.per_hour messages an hour and
 * approval.per_day a day; an install the holder refused cannot have another message sent for
 * approval.device_block_hours. Such a request is stored and stays `pending` until it expires, and never replaces the
 * holder's open request. A request that is sent replaces the open one, whose message is edited to "Bu so'rov eskirdi".
 */
class SignInApproval
{
    public const SIGN_IN = 'sign_in';
    public const PHONE_CHANGE = 'phone_change';

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const DENIED = 'denied';
    // Replaced by a newer request, declined in the app, or its approval was read: nothing more comes of it
    public const SPENT = 'spent';

    public function __construct(
        protected BotMessages $bot,
    ) {}

    /**
     * @return array{id: string, token: string, match_code: string, expires_in: int}
     */
    public function open(User $user, string $phone, DeviceInfo $device, string $purpose = self::SIGN_IN, ?string $newPhone = null, ?int $ttl = null): array
    {
        $ttl ??= max(60, (int) config('customer_app.approval.ttl', 600));
        $id = Tokens::publicId();
        $token = Tokens::secret();
        $code = random_int(10, 99);

        Cache::lock('auth:approval:user:' . $user->id, 10)->block(5, function () use ($user, $phone, $device, $purpose, $newPhone, $ttl, $id, $token, $code) {
            $send = AccountLinkingService::hasTelegram($user) && $this->maySend($user, $device);

            if ($send) {
                $this->supersede((int) $user->id);
                StandIn::memory()->put(self::openKey((int) $user->id), $id, $ttl);
            }

            $this->store([
                'id' => $id,
                'token_hash' => Tokens::hash($token),
                'user_id' => (int) $user->id,
                'phone' => $phone,
                'new_phone' => $newPhone,
                'device' => $device->toArray(),
                'code' => $code,
                'state' => self::PENDING,
                'purpose' => $purpose,
                'sent' => $send,
                'message_id' => null,
                'expires_at' => now()->getTimestamp() + $ttl,
            ]);
            StandIn::memory()->put('auth:approval:' . Tokens::hash($token), $id, $ttl);

            if ($send) {
                $text = $purpose === self::PHONE_CHANGE ? BotMessages::phoneChangeRequest((string) $newPhone) : BotMessages::signInRequest($device, now());
                $this->bot->sendAfterResponse((string) $user->telegram_id, $text, self::buttons($id, $code), fn (int $messageId) => $this->messageSent($id, $messageId));
            }
        });

        return ['id' => $id, 'token' => $token, 'match_code' => (string) $code, 'expires_in' => $ttl];
    }

    /**
     * A bot button: `$choice` is the picked number, or `n` ("Bu men emas"). Null: the press changed nothing (an
     * unknown, answered, replaced or expired request, or a presser who is not the account's holder).
     *
     * @return self::APPROVED|self::DENIED|null
     */
    public function press(string $id, int|string|null $fromId, string $choice): ?string
    {
        return $this->locked($id, function () use ($id, $fromId, $choice) {
            $entry = $this->entry($id);
            if ($entry === null || $entry['state'] !== self::PENDING || !$entry['sent'] || $fromId === null) {
                return null;
            }

            $user = User::find($entry['user_id']);
            if (!$user || !AccountLinkingService::hasTelegram($user) || !hash_equals((string) $user->telegram_id, (string) $fromId)) {
                return null;
            }

            $entry['state'] = $choice !== 'n' && ctype_digit($choice) && (int) $choice === (int) $entry['code'] ? self::APPROVED : self::DENIED;
            $this->store($entry);
            $this->closeOpen($entry);

            if ($entry['state'] === self::DENIED) {
                BotCode::holderRefused((int) $entry['user_id']);
                // The install the holder refused cannot make the bot write to them again for a day
                StandIn::memory()->put(self::blockKey((int) $entry['user_id'], (string) $entry['device']['uuid_hash']), true,
                    max(1, (int) config('customer_app.approval.device_block_hours', 24)) * 3600);
            }

            return $entry['state'];
        });
    }

    /**
     * The app asks for the state of its sign-in request. An approval is handed out once: the next read is a 410.
     *
     * @return array{state: self::PENDING|self::APPROVED, entry: array<string, mixed>}
     *
     * @throws IdentityRefusal 410 approval_denied, approval_expired
     */
    public function read(string $token): array
    {
        $id = $this->idOf($token);

        return $this->locked($id, function () use ($id, $token) {
            $entry = $this->signInEntry($id, $token);

            if ($entry['state'] === self::APPROVED) {
                $this->store(['state' => self::SPENT] + $entry);
            }

            return ['state' => $entry['state'], 'entry' => $entry];
        });
    }

    /**
     * "Telegram'ga kira olmayman": the app gives the request up, whether or not the holder answered yet.
     *
     * @return array<string, mixed> the request
     *
     * @throws IdentityRefusal 410 approval_denied, approval_expired
     */
    public function giveUp(string $token): array
    {
        $id = $this->idOf($token);

        return $this->locked($id, function () use ($id, $token) {
            $entry = $this->signInEntry($id, $token);

            $this->store(['state' => self::SPENT] + $entry);
            $this->closeOpen($entry);
            if ($entry['state'] === self::PENDING) {
                $this->editMessage($entry, BotMessages::SUPERSEDED);
            }

            return $entry;
        });
    }

    /**
     * The state of a request by its id (a phone change asks through its own token): null once it is gone.
     *
     * @return self::PENDING|self::APPROVED|self::DENIED|self::SPENT|null
     */
    public function state(string $id): ?string
    {
        return $this->entry($id)['state'] ?? null;
    }

    public function forget(string $id): void
    {
        $this->locked($id, function () use ($id) {
            $entry = $this->entry($id);
            if ($entry !== null && $entry['state'] === self::PENDING) {
                $this->store(['state' => self::SPENT] + $entry);
                $this->closeOpen($entry);
                $this->editMessage($entry, BotMessages::SUPERSEDED);
            }
        });
    }

    /**
     * @return array<int, array<int, array{text: string, callback_data: string}>>
     */
    private static function buttons(string $id, int $code): array
    {
        $numbers = [$code];
        while (count($numbers) < 3) {
            $other = random_int(10, 99);
            if (!in_array($other, $numbers, true)) {
                $numbers[] = $other;
            }
        }
        shuffle($numbers);

        return [
            array_map(fn (int $number) => ['text' => (string) $number, 'callback_data' => "apv:{$id}:{$number}"], $numbers),
            [['text' => BotMessages::NOT_ME, 'callback_data' => "apv:{$id}:n"]],
        ];
    }

    private function maySend(User $user, DeviceInfo $device): bool
    {
        if (StandIn::memory()->has(self::blockKey((int) $user->id, $device->uuidHash))) {
            return false;
        }

        $hour = 'auth:approval:hour:' . $user->id;
        $day = 'auth:approval:day:' . $user->id;
        if (RateLimiter::tooManyAttempts($hour, max(1, (int) config('customer_app.approval.per_hour', 3)))
            || RateLimiter::tooManyAttempts($day, max(1, (int) config('customer_app.approval.per_day', 5)))) {
            return false;
        }

        RateLimiter::hit($hour, 3600);
        RateLimiter::hit($day, 86400);

        return true;
    }

    /**
     * One open request an account: the one before stops counting and its message says so.
     */
    private function supersede(int $userId): void
    {
        $previous = StandIn::memory()->get(self::openKey($userId));
        if (!is_string($previous)) {
            return;
        }

        $this->locked($previous, function () use ($previous) {
            $entry = $this->entry($previous);
            if ($entry !== null && $entry['state'] === self::PENDING) {
                $this->store(['state' => self::SPENT] + $entry);
                $this->editMessage($entry, BotMessages::SUPERSEDED);
            }
        });
    }

    /**
     * Telegram took the message (after the response): its id is kept for the edits. A request that stopped counting
     * meanwhile gets its message edited now.
     */
    private function messageSent(string $id, int $messageId): void
    {
        $this->locked($id, function () use ($id, $messageId) {
            $entry = $this->entry($id);
            if ($entry === null) {
                return;
            }

            $entry['message_id'] = $messageId;
            $this->store($entry);
            if ($entry['state'] === self::SPENT) {
                $this->editMessage($entry, BotMessages::SUPERSEDED);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function editMessage(array $entry, string $text): void
    {
        if (!$entry['sent'] || $entry['message_id'] === null) {
            return;
        }

        $chat = User::whereKey($entry['user_id'])->value('telegram_id');
        if (filled($chat)) {
            $this->bot->edit((string) $chat, (int) $entry['message_id'], $text);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws IdentityRefusal
     */
    private function signInEntry(string $id, string $token): array
    {
        $entry = $this->entry($id);

        if ($entry === null || $entry['purpose'] !== self::SIGN_IN || !hash_equals((string) $entry['token_hash'], Tokens::hash($token))
            || $entry['state'] === self::SPENT) {
            throw new IdentityRefusal('approval_expired', 410);
        }
        if ($entry['state'] === self::DENIED) {
            throw new IdentityRefusal('approval_denied', 410);
        }

        return $entry;
    }

    /**
     * @throws IdentityRefusal
     */
    private function idOf(string $token): string
    {
        $id = StandIn::memory()->get('auth:approval:' . Tokens::hash($token));
        if (!is_string($id)) {
            throw new IdentityRefusal('approval_expired', 410);
        }

        return $id;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function entry(string $id): ?array
    {
        $entry = Tokens::opened(StandIn::memory()->get('auth:approval:id:' . $id), ['phone', 'new_phone']);

        return $entry !== null && ($entry['expires_at'] ?? 0) > now()->getTimestamp() ? $entry : null;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function store(array $entry): void
    {
        StandIn::memory()->put('auth:approval:id:' . $entry['id'], Tokens::sealed($entry, ['phone', 'new_phone']), max(1, (int) $entry['expires_at'] - now()->getTimestamp()));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function closeOpen(array $entry): void
    {
        if (StandIn::memory()->get(self::openKey((int) $entry['user_id'])) === $entry['id']) {
            StandIn::memory()->forget(self::openKey((int) $entry['user_id']));
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(string $id, callable $callback): mixed
    {
        return Cache::lock('auth:approval:id:' . $id . ':lock', 10)->block(5, $callback);
    }

    private static function openKey(int $userId): string
    {
        return 'auth:approval:open:' . $userId;
    }

    private static function blockKey(int $userId, string $deviceHash): string
    {
        return 'auth:approval:block:' . $userId . ':' . $deviceHash;
    }
}
