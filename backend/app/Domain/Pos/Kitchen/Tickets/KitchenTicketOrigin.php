<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Closure;
use Illuminate\Support\Carbon;

/**
 * Which till printed a change's tickets itself (L review 2 #1): the cashier app prints what its own request sent or
 * voided; everybody else's (a waiter's phone, the browser, the panel, Telegram, the clock) is asked of a till.
 *
 * The offline queue says it itself (during()): a till's own operation was printed by it when it happened; a waiter's
 * operation relayed by the LAN hub was printed by the hub only when it says so (`printed_on_lan`). Kept per container
 * (one request), and only while during() runs.
 */
class KitchenTicketOrigin
{
    /** @var array{till: Device|null, at: Carbon|null, key: string|null}|null */
    private ?array $synced = null;

    public function __construct(private readonly PermissionService $permissions) {}

    /**
     * Runs one operation of the offline queue: $till printed its tickets itself (null: none did), it happened at $at,
     * $key is its op_id.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function during(?Device $till, ?Carbon $at, ?string $key, Closure $operation): mixed
    {
        $before = $this->synced;
        $this->synced = ['till' => $till, 'at' => $at, 'key' => $key];
        try {
            return $operation();
        } finally {
            $this->synced = $before;
        }
    }

    /**
     * The till that prints this change's tickets itself, on the printers it can reach; null: no till does.
     */
    public function printsItself(?User $actor): ?Device
    {
        if ($this->synced !== null) {
            return $this->synced['till'];
        }
        $device = $actor !== null ? $this->permissions->terminalOf($actor) : null;

        return $device !== null && self::isCashier($device, DeviceApp::tryFrom((string) request()->header(DeviceApp::HEADER, ''))) ? $device : null;
    }

    public function at(): ?Carbon
    {
        return $this->synced['at'] ?? null;
    }

    public function key(): ?string
    {
        return $this->synced['key'] ?? null;
    }

    /**
     * Whether the terminal runs the cashier app: it says so, it was recorded at pairing, or (paired before the app was
     * recorded) it has had a shift: a waiter's phone never opens one (BranchLan has the same rule for the hub).
     */
    public static function isCashier(Device $device, ?DeviceApp $claimed = null): bool
    {
        if ($device->type !== DeviceType::POS) {
            return false;
        }
        $app = $claimed ?? $device->app;

        return $app !== null
            ? $app === DeviceApp::CASHIER
            : PosShift::query()->where('device_id', $device->id)->exists();
    }
}
