<?php

namespace App\Domain\ClientErrors;

use App\Auth\AdminTokenGuard;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Wave P, step 6: who sent an error report, from the token only (never from the body): the user, the user's store (a
 * member of staff) and, on the POS endpoint, the terminal and its store. Nobody at all on a sign-in page.
 *
 * POST /client-errors has no auth middleware (a report from the sign-in page must get through): the token, when there
 * is one, is resolved here. A user token through the `sanctum` guard; a control centre session by looking its token
 * up without the `admin` guard, which would count the report as activity and keep an idle admin session alive (and
 * delete an expired one): an error report is not a request of the member. The session passes the same checks as the
 * guard: an admin token, not expired or idle, an active team member with two-factor on.
 *
 * Three classes of caller, each with budgets of its own (ClientErrorIngestor): a signed-in user, a terminal, and
 * nobody (`anonymous`: no token or a token that is no good), who is known only by the keyed hash of the address
 * (ClientErrorLimits::ipKey; the address itself is never kept).
 */
final class ClientErrorCaller
{
    private const ATTRIBUTE = 'client_errors.caller';

    public function __construct(
        public readonly ?int $userId = null,
        public readonly ?int $storeId = null,
        public readonly ?int $deviceId = null,
        /** A live control centre session: the only caller the `platform_admin` app is taken from */
        public readonly bool $admin = false,
        /** The keyed hash of an anonymous caller's address (an IPv6 address by its /64) */
        public readonly ?string $addressKey = null,
    ) {}

    /** The web endpoint's caller (resolved once per request: the rate limiter and the controller both ask) */
    public static function ofWeb(Request $request): self
    {
        $caller = $request->attributes->get(self::ATTRIBUTE);
        if ($caller instanceof self) {
            return $caller;
        }

        $caller = null;
        if ($request->bearerToken() !== null) {
            $user = $request->user('sanctum');
            if ($user instanceof User) {
                $caller = new self((int) $user->getKey(), $user->store_id !== null ? (int) $user->store_id : null);
            } else {
                $member = self::adminMember((string) $request->bearerToken());
                if ($member !== null) {
                    $caller = new self((int) $member->getKey(), admin: true);
                }
            }
        }
        $caller ??= new self(addressKey: ClientErrorLimits::ipKey((string) $request->ip()));
        $request->attributes->set(self::ATTRIBUTE, $caller);

        return $caller;
    }

    /** The POS endpoint's caller: the terminal of `auth:device` */
    public static function ofDevice(Device $device): self
    {
        return new self(null, $device->store_id !== null ? (int) $device->store_id : null, (int) $device->getKey());
    }

    public function isAnonymous(): bool
    {
        return $this->userId === null && $this->deviceId === null;
    }

    /** `user`, `device` or `anonymous`: the class whose budgets the caller spends */
    public function kind(): string
    {
        return $this->userId !== null ? 'user' : ($this->deviceId !== null ? 'device' : 'anonymous');
    }

    /** The caller within its class: the user, the terminal, or the address's keyed hash */
    public function key(): string
    {
        return (string) ($this->userId ?? $this->deviceId ?? $this->addressKey ?? 'unknown');
    }

    /** The member behind a live control centre session token; no write, no event */
    private static function adminMember(string $token): ?User
    {
        $model = Sanctum::$personalAccessTokenModel;
        $accessToken = $model::findToken($token);
        if (!$accessToken instanceof PersonalAccessToken || !AdminTokenGuard::isAdminToken($accessToken) || AdminTokenGuard::hasExpired($accessToken)) {
            return null;
        }
        $user = $accessToken->tokenable;

        return $user instanceof User && $user->isActivePlatformStaff() && $user->hasTwoFactorEnabled() ? $user : null;
    }
}
