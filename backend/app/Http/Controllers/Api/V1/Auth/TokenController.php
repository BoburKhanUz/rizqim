<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\AuthTokenException;
use App\Services\Auth\EndedSessionPush;
use App\Services\Auth\TokenService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Refreshing a device-bound session and logging out (this device, or everywhere).
 */
#[Group('Auth')]
class TokenController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected TokenService $tokens,
    ) {}

    /**
     * POST /auth/refresh {refresh_token, device_uuid}: spends the refresh token, returns a new access + refresh pair.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{token: string, token_expires_at: string, refresh_token: string, refresh_token_expires_at: string, device: array{uuid: string, type: string, name: string, platform: string|null, app_version: string|null, store_id: int|null, branch_id: int|null, user: array{id: int, name: string, role: string}|null, has_push_token: bool, last_seen_at: string|null, revoked_at: string|null, created_at: string|null}}}')]
    public function refresh(Request $request): JsonResponse
    {
        $request->validate([
            'refresh_token' => 'required|string|max:200',
            'device_uuid' => 'required|uuid',
        ]);

        try {
            $issued = $this->tokens->refresh($request->string('refresh_token')->toString(), $request->string('device_uuid')->toString());
        } catch (AuthTokenException $e) {
            // Phase 9 (C0-S1): a session ended for anything but running out (a reused or foreign token: the family was
            // revoked) leaves no known install of the customer app behind, also once its refresh rows are pruned.
            // A token that ran out is marked revoked when it is first presented, no earlier than its own time, and an
            // app that asks with it again is no thief: the rule of logoutByRefreshToken, revoked BEFORE its time
            $presented = RefreshToken::where('token_hash', TokenService::hash($request->string('refresh_token')->toString()))->first();
            $ended = $presented !== null && ($presented->used_at !== null
                || ($presented->revoked_at !== null && $presented->revoked_at->lessThan($presented->expires_at)));
            if ($ended && $presented->device) {
                // (unless a later session lives on the device: a token of before says nothing about it)
                app(KnownDevices::class)->forgetEndedDevice($presented->device);
            }
            // C0-S2: no session is left on the device (also one that ran out): no more pushes to it
            if ($presented?->device) {
                EndedSessionPush::clear($presented->device);
            }

            return $this->error($e->getMessage(), $e->data(), $e->status);
        }

        return $this->success($issued->toArray(), 'Sessiya yangilandi.');
    }

    /**
     * POST /auth/logout: ends the session this token belongs to. A device-bound token also ends the device's refresh
     * tokens; a Mini App token just stops working.
     *
     * Without a valid access token (it ran out), the body's `refresh_token` names the session to end; the answer is
     * the same whatever that token is.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: null}')]
    #[ApiDocResponse(401, 'Neither a valid access token nor a refresh_token in the body', type: 'array{message: string}')]
    public function logout(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user === null) {
            $this->logoutByRefreshToken((string) $request->input('refresh_token'));

            return $this->success(null, 'Tizimdan chiqdingiz.');
        }

        // The stored token behind the request (a TransientToken from a session has no row to delete)
        $tokenId = data_get($user->currentAccessToken(), 'id');
        $token = $tokenId ? PersonalAccessToken::find($tokenId) : null;

        if ($token) {
            $device = $token->getAttribute('device_id') ? Device::find($token->getAttribute('device_id')) : null;
            if ($device && $device->user_id !== null && (int) $device->user_id === (int) $user->id) {
                $this->tokens->revokeUserDevice($user, $device);
                // Phase 9 (C0-S1): a signed-out install of the customer app is new to the account again
                app(KnownDevices::class)->forgetDevice($device);
            }
            $token->delete();
        }

        return $this->success(null, 'Tizimdan chiqdingiz.');
    }

    /**
     * Sign-out without a valid access token (AuthenticateOrRefreshToken): the refresh token names the session. Whatever
     * it is, the caller hears the same answer.
     *
     * - a live one, or one that ran out: the session on its device ends and the install is forgotten;
     * - one that was spent already (rotated): a copy, as on POST /auth/refresh: its whole family ends (and, unless a
     *   later session lives on the device, the install is forgotten and gets no more pushes);
     * - unknown, or revoked before its time (signed out, family revoked): nothing.
     */
    private function logoutByRefreshToken(string $refreshToken): void
    {
        $device = DB::transaction(function () use ($refreshToken): ?Device {
            $current = RefreshToken::where('token_hash', TokenService::hash($refreshToken))->lockForUpdate()->first();
            if (!$current || ($current->revoked_at !== null && $current->revoked_at->lessThan($current->expires_at))) {
                return null;
            }

            $device = $current->device;
            $owner = $current->user;
            if ($current->used_at !== null || !$device || !$owner || (int) $device->user_id !== (int) $owner->id) {
                $this->tokens->revokeFamily($current->family_id, $device);
            } else {
                $this->tokens->revokeUserDevice($owner, $device);
            }

            return $device;
        }, 3); // a sign-in on the same install takes the device first: one of the two may be a deadlock's victim

        if ($device) {
            app(KnownDevices::class)->forgetEndedDevice($device);
            EndedSessionPush::clear($device);
        }
    }

    /**
     * POST /auth/logout-all: ends every session of the user on every device (staff PIN sessions included).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: null}')]
    public function logoutAll(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->tokens->revokeAllForUser($user, ownDoing: true);
        // Phase 9 (C0-S1): every install of the customer app is new to the account again
        app(KnownDevices::class)->forgetAll($user);

        return $this->success(null, 'Barcha qurilmalardan chiqdingiz.');
    }
}
