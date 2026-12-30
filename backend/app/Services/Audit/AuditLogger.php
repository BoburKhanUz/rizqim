<?php

namespace App\Services\Audit;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the store's harakatlar jurnali (audit log). Callers pass what changed; this works out the actor (the signed-in
 * user and/or the terminal), the store and branch, keeps only the fields that actually differ and runs everything
 * through AuditRedactor, so no PIN, token, card or clear phone number is stored.
 */
class AuditLogger
{
    /**
     * @param  array<string, mixed>  $before  the subject's fields before the change
     * @param  array<string, mixed>  $after  the same fields after it (only the differing keys are kept)
     * @param  array<string, mixed>  $meta  extra context (reason, note, ...)
     * @param  array{store_id?: ?int, branch_id?: ?int, actor?: ?User, device?: ?Device, ip?: ?string, user_agent?: ?string}  $context
     *   ip / user_agent (P4-11, admin API): the client's, also when nobody is signed in yet (a failed admin sign-in)
     */
    public function record(string $action, ?Model $subject = null, array $before = [], array $after = [], array $meta = [], array $context = []): AuditLog
    {
        return AuditLog::create($this->entry($action, $subject, $before, $after, $meta, $context));
    }

    /**
     * One entry for each of many new subjects of one store, as record() would write it, in one statement.
     *
     * @template TModel of Model
     *
     * @param  array<array-key, TModel>  $subjects  each with its store_id
     * @param  callable(TModel): array<string, mixed>  $after
     * @param  array<string, mixed>  $meta
     */
    public function recordEach(string $action, array $subjects, callable $after, array $meta = []): void
    {
        $actor = $this->currentUser();
        $context = ['actor' => $actor, 'device' => $this->currentDevice($actor)];
        $now = now();
        AuditLog::query()->insert(array_values(array_map(
            fn (Model $subject) => (new AuditLog($this->entry($action, $subject, [], $after($subject), $meta, $context)))->setCreatedAt($now)->getAttributes(),
            $subjects,
        )));
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $meta
     * @param  array{store_id?: ?int, branch_id?: ?int, actor?: ?User, device?: ?Device, ip?: ?string, user_agent?: ?string}  $context
     * @return array<string, mixed>
     */
    private function entry(string $action, ?Model $subject, array $before, array $after, array $meta, array $context): array
    {
        $actor = array_key_exists('actor', $context) ? $context['actor'] : $this->currentUser();
        $device = array_key_exists('device', $context) ? $context['device'] : $this->currentDevice($actor);

        [$before, $after] = $this->diff($before, $after);

        $storeId = $context['store_id'] ?? $this->attribute($subject, 'store_id') ?? $device->store_id ?? $actor->store_id ?? null;
        $branchId = array_key_exists('branch_id', $context)
            ? $context['branch_id']
            : ($this->attribute($subject, 'branch_id') ?? $device?->branch_id);

        return [
            'user_id' => $actor?->id,
            'device_id' => $device?->id,
            'store_id' => $storeId,
            'branch_id' => $branchId,
            'action' => $action,
            'model_type' => $subject ? $subject->getMorphClass() : null,
            'model_id' => $subject?->getKey(),
            'before' => $before ? AuditRedactor::clean($before) : null,
            'after' => $after ? AuditRedactor::clean($after) : null,
            'payload_json' => $meta ? AuditRedactor::clean($meta) : null,
            'ip' => array_key_exists('ip', $context) ? $context['ip'] : $this->ipOf($actor, $device),
            'user_agent' => isset($context['user_agent']) ? mb_substr($context['user_agent'], 0, 255) : null,
        ];
    }

    /**
     * The request's address when staff or a terminal acted. A customer's address (cancelling their own order, ...) is
     * personal data the store's log has no use for, so it is never stored; nor is a webhook's or the system's.
     */
    private function ipOf(?User $actor, ?Device $device): ?string
    {
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return null;
        }

        $staff = $device !== null || ($actor !== null && $actor->role !== UserRole::CUSTOMER);

        return $staff ? request()->ip() : null;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function diff(array $before, array $after): array
    {
        if ($before === [] || $after === []) {
            return [$before, $after];
        }

        $keys = array_unique([...array_keys($before), ...array_keys($after)]);
        $changedBefore = [];
        $changedAfter = [];

        foreach ($keys as $key) {
            $old = $this->normalize($before[$key] ?? null);
            $new = $this->normalize($after[$key] ?? null);
            if ($old !== $new) {
                $changedBefore[$key] = $before[$key] ?? null;
                $changedAfter[$key] = $after[$key] ?? null;
            }
        }

        return [$changedBefore, $changedAfter];
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            is_int($value), is_float($value) => (string) (0 + $value),
            is_numeric($value) => (string) (0 + $value), // '50000.00' and 50000 are the same price
            default => $value,
        };
    }

    private function attribute(?Model $subject, string $key): ?int
    {
        $value = $subject?->getAttribute($key);

        return $value !== null ? (int) $value : null;
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /**
     * The terminal acting: its own token (device guard), or the device a staff PIN session token is bound to.
     */
    private function currentDevice(?User $actor): ?Device
    {
        // Set by App\Auth\DeviceTokenGuard when a terminal's own token authenticated this request
        $device = app()->runningInConsole() && !app()->runningUnitTests() ? null : request()->attributes->get('device');
        if ($device instanceof Device) {
            return $device;
        }

        $deviceId = $actor ? data_get($actor->currentAccessToken(), 'device_id') : null;

        return $deviceId ? Device::find($deviceId) : null;
    }
}
