<?php

namespace App\Domain\Pos\Setup;

use App\Domain\Pos\Kitchen\ExpoScope;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * The branch's POS settings (branches.pos_settings, P3-13, POS_SPEC 10.3): the keys a branch may set, their defaults
 * and how a stored value reads. Unknown keys are never kept; a stored value that no longer fits (a hand edit, an older
 * shape) reads as the default instead of reaching a terminal.
 *
 * - `mode`: counter (quick till), table (waiters and a table map) or hybrid.
 * - `printing_device_id`: the public id (uuid) of the "chop etuvchi" till, which prints the tickets of online orders.
 * - `screen_lock_minutes`: idle minutes until the terminal locks its screen (0: never).
 * - `queue_numbers`: a queue number for every counter order.
 * - `cashier_discount_max_percent` (P3-37): the discount a cashier (pos.take_payment without orders.discount) may give
 *   alone, "0.00"-"100.00"; above it, or when null or 0, a manager's PIN.
 * - `alerts`: thresholds that alert the owner/manager; null switches one off. `open_room_hours` (a room open for
 *   this long), `void_amount` (a voided line worth at least this), `discount_percent` (a discount of at least this
 *   percent), `unaccepted_online_minutes` (an online order nobody accepted for this long), `cash_out_amount` (P3-37:
 *   one cash movement out of the drawer — cash out, wage, purchase — of at least this).
 * - `holidays`: dates (YYYY-MM-DD) the branch's holiday tariff applies on.
 * - `booking_slot_minutes`: how long a booking holds its room when it has no end time (30-1440); null: the default of
 *   config/pos_bookings.php (read by App\Domain\Pos\Booking\PosSettingsReader).
 * - `booking_confirmation` (P3-38): the confirmation the guest is sent (App\Domain\Pos\Booking\BookingConfirmationService).
 *   `auto_send` (default true): sent by itself when a booking becomes confirmed; `sms` (default false, an SMS costs
 *   money): SMS may be used when the guest has no Telegram; `cancel_policy`: the branch's cancellation rule shown in it
 *   (up to 300 characters, null: none). Merged key by key like `alerts`.
 * - `auto_print_bill` (P6 stage A, owner decision 03.11.2026; default true): the waiter's "Schyot so'rash" makes the
 *   bill and asks the till to print the pre-check by itself (App\Domain\Pos\Billing\BillPrintRequests); `bill_printer`:
 *   the id of an active receipt printer of the branch it is printed on (null: the receipt printer of the printing till).
 * - `debt_reminders` (wave U-1, App\Domain\Pos\Accounts\DebtReminderService): the reminder of a nasiya debt a manager
 *   sends the customer on Telegram by hand. `enabled` (default false: the owner switches it on), `cooldown_days` (one
 *   reminder per account in this many days, 1-30, default 3). Merged key by key like `booking_confirmation`.
 * - `split_step` (wave L, finding 10; POS_SPEC 2.9): the whole step, in so'm, each bill of an equal split goes in (one of
 *   SPLIT_STEPS, default 100), so that a share can be paid in banknotes; the rest is on the first bill (BillSplitter).
 * - P6-11 `profile` and `modules` (FORMAT_KEYS): the branch's format profile (FormatProfile, `choyxona` when not
 *   set) and the owner's module overrides ({module: bool}, only where they differ from the profile). Read with
 *   format(), written only by PUT /owner/pos/format (withFormat()); the POS settings endpoint neither shows nor takes
 *   them, and merge() carries them over unchanged. The effective modules: PosModules.
 * - `expo_scope` (KDS_KEYS, owner decision 03.11.2026): which orders go through the expo station (ExpoScope: `all`, the
 *   default, or `multi_station`). Read with expoScope(), written only by PUT /owner/kds/expo-scope (withExpoScope());
 *   like the format keys the POS settings endpoint neither shows nor takes it and merge() carries it over unchanged.
 */
final class PosSettings
{
    public const MODES = ['counter', 'table', 'hybrid'];

    /** Keys written by the API, in the order they are shown. */
    public const KEYS = ['mode', 'printing_device_id', 'screen_lock_minutes', 'queue_numbers', 'cashier_discount_max_percent', 'alerts', 'holidays', 'booking_slot_minutes', 'booking_confirmation', 'auto_print_bill', 'bill_printer', 'debt_reminders', 'split_step'];

    /** P6-11: kept by merge(), written by withFormat() only. */
    public const FORMAT_KEYS = ['profile', 'modules'];

    /** Kept by merge(), written by withExpoScope() only (the KDS settings, PUT /owner/kds/expo-scope). */
    public const KDS_KEYS = ['expo_scope'];

    public const ALERT_KEYS = ['open_room_hours', 'void_amount', 'discount_percent', 'unaccepted_online_minutes', 'cash_out_amount'];

    /** Alert thresholds that are money or a percent (decimal strings); the others are whole numbers. */
    public const DECIMAL_ALERT_KEYS = ['void_amount', 'discount_percent', 'cash_out_amount'];

    public const BOOKING_CONFIRMATION_KEYS = ['auto_send', 'sms', 'cancel_policy'];

    public const CANCEL_POLICY_MAX = 300;

    public const DEBT_REMINDER_KEYS = ['enabled', 'cooldown_days'];

    public const DEBT_REMINDER_COOLDOWN_DEFAULT = 3;

    public const DEBT_REMINDER_COOLDOWN_MIN = 1;

    public const DEBT_REMINDER_COOLDOWN_MAX = 30;

    /** In so'm; 1: to the so'm. */
    public const SPLIT_STEPS = [1, 100, 500, 1000];

    public const SPLIT_STEP_DEFAULT = 100;

    public const DEFAULT_BUSINESS_DAY_START = '05:00';

    public const MAX_HOLIDAYS = 400;

    /**
     * @return array{mode: string, printing_device_id: string|null, screen_lock_minutes: int, queue_numbers: bool, cashier_discount_max_percent: string|null, alerts: array{open_room_hours: int|null, void_amount: string|null, discount_percent: string|null, unaccepted_online_minutes: int|null, cash_out_amount: string|null}, holidays: list<string>, booking_slot_minutes: int|null, booking_confirmation: array{auto_send: bool, sms: bool, cancel_policy: string|null}, auto_print_bill: bool, bill_printer: int|null, debt_reminders: array{enabled: bool, cooldown_days: int}, split_step: int}
     */
    public static function defaults(): array
    {
        return [
            'mode' => 'hybrid',
            'printing_device_id' => null,
            'screen_lock_minutes' => 5,
            'queue_numbers' => false,
            'cashier_discount_max_percent' => '10.00',
            'alerts' => [
                'open_room_hours' => 6,
                'void_amount' => '200000.00',
                'discount_percent' => '10.00',
                'unaccepted_online_minutes' => 3,
                'cash_out_amount' => '500000.00',
            ],
            'holidays' => [],
            'booking_slot_minutes' => null,
            'booking_confirmation' => [
                'auto_send' => true,
                'sms' => false,
                'cancel_policy' => null,
            ],
            'auto_print_bill' => true,
            'bill_printer' => null,
            'debt_reminders' => [
                'enabled' => false,
                'cooldown_days' => self::DEBT_REMINDER_COOLDOWN_DEFAULT,
            ],
            'split_step' => self::SPLIT_STEP_DEFAULT,
        ];
    }

    /**
     * The settings as a terminal and the panel read them: every key present, stored values over the defaults.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array{mode: string, printing_device_id: string|null, screen_lock_minutes: int, queue_numbers: bool, cashier_discount_max_percent: string|null, alerts: array{open_room_hours: int|null, void_amount: string|null, discount_percent: string|null, unaccepted_online_minutes: int|null, cash_out_amount: string|null}, holidays: list<string>, booking_slot_minutes: int|null, booking_confirmation: array{auto_send: bool, sms: bool, cancel_policy: string|null}, auto_print_bill: bool, bill_printer: int|null, debt_reminders: array{enabled: bool, cooldown_days: int}, split_step: int}
     */
    public static function resolve(?array $stored): array
    {
        $settings = self::defaults();
        $stored ??= [];

        if (isset($stored['mode']) && is_string($stored['mode']) && in_array($stored['mode'], self::MODES, true)) {
            $settings['mode'] = $stored['mode'];
        }
        if (array_key_exists('printing_device_id', $stored)) {
            $settings['printing_device_id'] = is_string($stored['printing_device_id']) && $stored['printing_device_id'] !== '' ? $stored['printing_device_id'] : null;
        }
        if (isset($stored['screen_lock_minutes']) && is_int($stored['screen_lock_minutes']) && $stored['screen_lock_minutes'] >= 0 && $stored['screen_lock_minutes'] <= 240) {
            $settings['screen_lock_minutes'] = $stored['screen_lock_minutes'];
        }
        if (isset($stored['queue_numbers']) && is_bool($stored['queue_numbers'])) {
            $settings['queue_numbers'] = $stored['queue_numbers'];
        }
        if (array_key_exists('cashier_discount_max_percent', $stored)) {
            $value = $stored['cashier_discount_max_percent'];
            if ($value === null) {
                $settings['cashier_discount_max_percent'] = null;
            } elseif (is_numeric($value) && (float) $value >= 0 && (float) $value <= 100) {
                $settings['cashier_discount_max_percent'] = Money::of($value)->toString();
            }
        }

        $alerts = is_array($stored['alerts'] ?? null) ? $stored['alerts'] : [];
        foreach (self::ALERT_KEYS as $key) {
            if (!array_key_exists($key, $alerts)) {
                continue; // not set: the default
            }
            $value = $alerts[$key];
            $settings['alerts'][$key] = match (true) {
                $value === null => null, // switched off
                !in_array($key, self::DECIMAL_ALERT_KEYS, true) => is_int($value) && $value > 0 ? $value : $settings['alerts'][$key],
                is_numeric($value) && (float) $value >= 0 => Money::of($value)->toString(),
                default => $settings['alerts'][$key],
            };
        }

        if (isset($stored['booking_slot_minutes']) && is_int($stored['booking_slot_minutes']) && $stored['booking_slot_minutes'] >= 30 && $stored['booking_slot_minutes'] <= 1440) {
            $settings['booking_slot_minutes'] = $stored['booking_slot_minutes'];
        }

        if (isset($stored['auto_print_bill']) && is_bool($stored['auto_print_bill'])) {
            $settings['auto_print_bill'] = $stored['auto_print_bill'];
        }
        if (array_key_exists('bill_printer', $stored)) {
            $settings['bill_printer'] = is_int($stored['bill_printer']) && $stored['bill_printer'] > 0 ? $stored['bill_printer'] : null;
        }

        $holidays = is_array($stored['holidays'] ?? null) ? $stored['holidays'] : [];
        $settings['holidays'] = self::normalizeHolidays(array_filter($holidays, 'is_string'));

        $confirmation = is_array($stored['booking_confirmation'] ?? null) ? $stored['booking_confirmation'] : [];
        foreach (['auto_send', 'sms'] as $key) {
            if (isset($confirmation[$key]) && is_bool($confirmation[$key])) {
                $settings['booking_confirmation'][$key] = $confirmation[$key];
            }
        }
        if (array_key_exists('cancel_policy', $confirmation)) {
            $settings['booking_confirmation']['cancel_policy'] = self::cancelPolicy($confirmation['cancel_policy']);
        }

        // Wave U-1: off unless the owner switched it on; a stored value outside the range is the default
        $reminders = is_array($stored['debt_reminders'] ?? null) ? $stored['debt_reminders'] : [];
        if (isset($reminders['enabled']) && is_bool($reminders['enabled'])) {
            $settings['debt_reminders']['enabled'] = $reminders['enabled'];
        }
        if (isset($reminders['cooldown_days']) && is_int($reminders['cooldown_days'])
            && $reminders['cooldown_days'] >= self::DEBT_REMINDER_COOLDOWN_MIN && $reminders['cooldown_days'] <= self::DEBT_REMINDER_COOLDOWN_MAX) {
            $settings['debt_reminders']['cooldown_days'] = $reminders['cooldown_days'];
        }

        if (in_array($stored['split_step'] ?? null, self::SPLIT_STEPS, true)) {
            $settings['split_step'] = $stored['split_step'];
        }

        return $settings;
    }

    /**
     * What to store after a change: the current settings with the request's keys applied. `alerts` merges key by key
     * (a key sent as null switches that alert off); every other key replaces its value.
     *
     * @param  array<string, mixed>|null  $stored
     * @param  array<string, mixed>  $changes  validated input (only the keys of KEYS)
     * @return array<string, mixed>
     */
    public static function merge(?array $stored, array $changes): array
    {
        $settings = self::resolve($stored);

        foreach (self::KEYS as $key) {
            if (!array_key_exists($key, $changes)) {
                continue;
            }

            if ($key === 'alerts') {
                foreach (self::ALERT_KEYS as $alert) {
                    if (array_key_exists($alert, $changes['alerts'])) {
                        $value = $changes['alerts'][$alert];
                        $settings['alerts'][$alert] = $value === null ? null : (in_array($alert, self::DECIMAL_ALERT_KEYS, true) ? Money::of($value)->toString() : (int) $value);
                    }
                }
                continue;
            }

            if ($key === 'booking_confirmation') {
                foreach (self::BOOKING_CONFIRMATION_KEYS as $field) {
                    if (array_key_exists($field, $changes['booking_confirmation'])) {
                        $value = $changes['booking_confirmation'][$field];
                        $settings['booking_confirmation'][$field] = $field === 'cancel_policy' ? self::cancelPolicy($value) : (bool) $value;
                    }
                }
                continue;
            }

            if ($key === 'debt_reminders') {
                foreach (self::DEBT_REMINDER_KEYS as $field) {
                    if (array_key_exists($field, $changes['debt_reminders'])) {
                        $value = $changes['debt_reminders'][$field];
                        $settings['debt_reminders'][$field] = $field === 'enabled' ? (bool) $value : (int) $value;
                    }
                }
                continue;
            }

            $settings[$key] = match ($key) {
                'holidays' => self::normalizeHolidays($changes['holidays']),
                'screen_lock_minutes' => (int) $changes['screen_lock_minutes'],
                'queue_numbers' => (bool) $changes['queue_numbers'],
                'split_step' => (int) $changes['split_step'],
                'auto_print_bill' => (bool) $changes['auto_print_bill'],
                'bill_printer' => $changes['bill_printer'] === null ? null : (int) $changes['bill_printer'],
                'booking_slot_minutes' => $changes['booking_slot_minutes'] === null ? null : (int) $changes['booking_slot_minutes'],
                'cashier_discount_max_percent' => $changes['cashier_discount_max_percent'] === null ? null : Money::of($changes['cashier_discount_max_percent'])->toString(),
                default => $changes[$key],
            };
        }

        // P6-11: the format profile and module overrides are not this endpoint's: carried over as stored (the KDS keys
        // too)
        return $settings + self::storedFormat($stored) + self::storedKds($stored);
    }

    /**
     * Which orders go through the branch's expo station: the stored `expo_scope`, the default (`all`) when not set or
     * not a known value.
     *
     * @param  array<string, mixed>|null  $stored
     */
    public static function expoScope(?array $stored): ExpoScope
    {
        return (is_string($stored['expo_scope'] ?? null) ? ExpoScope::tryFrom($stored['expo_scope']) : null) ?? ExpoScope::DEFAULT;
    }

    /**
     * What to store after the expo scope changed: the settings with `expo_scope` set.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, mixed>
     */
    public static function withExpoScope(?array $stored, ExpoScope $scope): array
    {
        return ['expo_scope' => $scope->value] + self::merge($stored, []);
    }

    /**
     * The KDS keys as stored (only a valid value; nothing when never set).
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, mixed>
     */
    private static function storedKds(?array $stored): array
    {
        $scope = is_string($stored['expo_scope'] ?? null) ? ExpoScope::tryFrom($stored['expo_scope']) : null;

        return $scope !== null ? ['expo_scope' => $scope->value] : [];
    }

    /**
     * P6-11: the branch's format profile and the owner's module overrides as stored: an unknown profile reads as the
     * default (choyxona), unknown modules and non-boolean values are dropped.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array{profile: FormatProfile, modules: array<string, bool>}
     */
    public static function format(?array $stored): array
    {
        $profile = is_string($stored['profile'] ?? null) ? FormatProfile::tryFrom($stored['profile']) : null;

        $modules = [];
        foreach (is_array($stored['modules'] ?? null) ? $stored['modules'] : [] as $key => $value) {
            if (is_string($key) && is_bool($value) && PosModule::tryFrom($key) !== null) {
                $modules[$key] = $value;
            }
        }
        ksort($modules);

        return ['profile' => $profile ?? FormatProfile::DEFAULT, 'modules' => $modules];
    }

    /**
     * P6-11: what to store after a format change: the settings with the profile, its overrides (only those that
     * differ from the profile's defaults; a module the profile locks off is never stored on) and, when given, the mode.
     *
     * @param  array<string, mixed>|null  $stored
     * @param  array<string, bool>  $modules  the overrides to keep, by module key
     * @return array<string, mixed>
     */
    public static function withFormat(?array $stored, FormatProfile $profile, array $modules, ?string $mode = null): array
    {
        $settings = self::merge($stored, $mode !== null ? ['mode' => $mode] : []);

        $defaults = array_map(fn (PosModule $module) => $module->value, $profile->modules());
        $locked = array_map(fn (PosModule $module) => $module->value, $profile->lockedOff());
        $overrides = [];
        foreach ($modules as $key => $on) {
            if (PosModule::tryFrom($key) === null || ($on && in_array($key, $locked, true))) {
                continue;
            }
            if ($on !== in_array($key, $defaults, true)) {
                $overrides[$key] = $on;
            }
        }
        ksort($overrides);

        $settings['profile'] = $profile->value;
        $settings['modules'] = $overrides;

        return $settings;
    }

    /**
     * The format keys as they are stored (nothing when never set, so a branch without a profile stays without one).
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, mixed>
     */
    private static function storedFormat(?array $stored): array
    {
        if ($stored === null || !array_key_exists('profile', $stored) && !array_key_exists('modules', $stored)) {
            return [];
        }
        $format = self::format($stored);

        return ['profile' => $format['profile']->value, 'modules' => $format['modules']];
    }

    /**
     * The cancellation rule as stored: trimmed text up to CANCEL_POLICY_MAX characters, null when empty or not text.
     */
    public static function cancelPolicy(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, self::CANCEL_POLICY_MAX);
    }

    /**
     * Valid, distinct dates, oldest first.
     *
     * @param  iterable<mixed>  $dates
     * @return list<string>
     */
    public static function normalizeHolidays(iterable $dates): array
    {
        $result = [];
        foreach ($dates as $date) {
            if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && CarbonImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') === $date) {
                $result[$date] = $date;
            }
        }
        ksort($result);

        return array_values($result);
    }

    /**
     * "05:00:00" (a time column) or "5:00" as "HH:MM".
     */
    public static function timeOf(mixed $value): string
    {
        return is_string($value) && preg_match('/^(\d{1,2}):(\d{2})/', $value, $match) === 1
            ? str_pad($match[1], 2, '0', STR_PAD_LEFT) . ':' . $match[2]
            : self::DEFAULT_BUSINESS_DAY_START;
    }

    /**
     * The business date (YYYY-MM-DD) a moment belongs to: the local date, minus a day before the branch's day start
     * (with a 05:00 start, 02:00 on Friday is still Thursday's business day).
     */
    public static function businessDate(\DateTimeInterface $at, string $timezone, string $startsAt): string
    {
        [$hour, $minute] = array_map('intval', explode(':', self::timeOf($startsAt)));
        $local = CarbonImmutable::instance($at)->setTimezone(new DateTimeZone($timezone));
        $start = $local->setTime($hour, $minute);

        return ($local->lessThan($start) ? $local->subDay() : $local)->format('Y-m-d');
    }
}
