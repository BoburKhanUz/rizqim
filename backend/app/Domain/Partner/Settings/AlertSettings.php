<?php

namespace App\Domain\Partner\Settings;

use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Domain\Partner\Pause\BranchPauses;
use App\Models\Branch;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRedactor;
use App\Services\Auth\PhoneOtpService;
use App\Support\ConcurrencyFailure;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): the SMS of a branch's unanswered alarm: on or off, and the numbers besides
 * the owner's and the managers'. Whole numbers go into the settings' row and to the SMS gateway (SendAlertSms), nowhere
 * else: answers and audit entries have them masked, and a failed query, whose message holds the row, is reported by its
 * SQLSTATE only.
 *
 * Changes are made under the branch's row lock (BranchPauses::lock): two confirmations at once cannot make a third
 * number, and a branch deleted meanwhile keeps none.
 */
class AlertSettings
{
    public function __construct(
        private readonly PhoneOtpService $otp,
        private readonly AuditLogger $audit,
    ) {}

    /** As it is now; a branch nobody changed has no row: SMS on, no numbers. */
    public static function of(int $storeId, int $branchId): PartnerAlertSettings
    {
        return PartnerAlertSettings::query()->where('store_id', $storeId)->where('branch_id', $branchId)->first()
            ?? new PartnerAlertSettings(['store_id' => $storeId, 'branch_id' => $branchId]);
    }

    /**
     * @return array<string, mixed> PartnerShapes::ALERT_SETTINGS
     */
    public static function shown(PartnerAlertSettings $settings): array
    {
        return [
            'branch_id' => $settings->branch_id,
            'sms_enabled' => $settings->sms_enabled,
            'sms_phones' => array_map(fn (array $row) => [
                'n' => $row['n'],
                'phone' => AuditRedactor::maskPhone($row['phone']),
                'verified_at' => PartnerTime::iso(CarbonImmutable::parse($row['verified_at'])),
            ], $settings->sms_extra_phones),
            'max_sms_phones' => (int) config('partner.sms_phones.max'),
        ];
    }

    /**
     * Whether a code may be sent to this number at all; nothing is written.
     */
    public function refusal(Branch $branch, string $phone): ?PhoneRefusal
    {
        return $this->quietly(fn () => $this->refusalIn(self::of((int) $branch->store_id, (int) $branch->id), $phone));
    }

    /**
     * @return PartnerAlertSettings|null null: the branch is gone
     */
    public function switchSms(int $storeId, int $branchId, bool $on): ?PartnerAlertSettings
    {
        return $this->change($storeId, $branchId, function (PartnerAlertSettings $settings, Branch $branch) use ($on) {
            if ($settings->sms_enabled !== $on) {
                $settings->fill(['sms_enabled' => $on])->save();
                $this->record('branch.alert_sms_changed', $branch, ['sms_enabled' => !$on], ['sms_enabled' => $on]);
            }

            return $settings;
        });
    }

    /**
     * The number whose holder read out the code takes the first free place. There already: nothing to check. No room: the
     * code is not looked at, so it works once a number is removed.
     */
    public function confirm(int $storeId, int $branchId, string $phone, string $code): PartnerAlertSettings|PhoneRefusal|null
    {
        return $this->change($storeId, $branchId, function (PartnerAlertSettings $settings, Branch $branch) use ($phone, $code) {
            $refusal = $this->refusalIn($settings, $phone);
            if ($refusal !== null) {
                return $refusal === PhoneRefusal::PHONE_EXISTS ? $settings : $refusal;
            }
            // A wrong guess is counted in this transaction, which commits on a refusal too
            $wrong = $this->otp->verifyFor(PhoneOtpService::PURPOSE_PARTNER_SMS_PHONE, $phone, $code);
            if ($wrong !== null) {
                return $wrong === PhoneOtpService::CODE_EXPIRED ? PhoneRefusal::CODE_EXPIRED : PhoneRefusal::CODE_INVALID;
            }

            $phones = $settings->sms_extra_phones;
            $n = min(array_diff(range(1, count($phones) + 1), array_column($phones, 'n')));
            $phones[] = ['n' => $n, 'phone' => $phone, 'verified_at' => CarbonImmutable::now()->startOfSecond()->toIso8601ZuluString()];
            usort($phones, fn (array $a, array $b) => $a['n'] <=> $b['n']);
            $settings->fill(['sms_extra_phones' => $phones])->save();
            $this->record('branch.alert_phone_added', $branch, [], ['n' => $n, 'phone' => $phone]);

            return $settings;
        });
    }

    /**
     * @return PartnerAlertSettings|null null: the branch is gone
     */
    public function remove(int $storeId, int $branchId, int $n): ?PartnerAlertSettings
    {
        return $this->change($storeId, $branchId, function (PartnerAlertSettings $settings, Branch $branch) use ($n) {
            foreach ($settings->sms_extra_phones as $row) {
                if ($row['n'] === $n) {
                    $settings->fill(['sms_extra_phones' => array_values(array_filter($settings->sms_extra_phones, fn (array $other) => $other['n'] !== $n))])->save();
                    $this->record('branch.alert_phone_removed', $branch, ['n' => $n, 'phone' => $row['phone']], []);
                }
            }

            return $settings;
        });
    }

    private function refusalIn(PartnerAlertSettings $settings, string $phone): ?PhoneRefusal
    {
        return match (true) {
            in_array($phone, array_column($settings->sms_extra_phones, 'phone'), true) => PhoneRefusal::PHONE_EXISTS,
            count($settings->sms_extra_phones) >= (int) config('partner.sms_phones.max') => PhoneRefusal::PHONE_LIMIT,
            default => null,
        };
    }

    /**
     * @template T
     *
     * @param  Closure(PartnerAlertSettings, Branch): T  $change
     * @return T|null null: no such branch in the store (any more)
     */
    private function change(int $storeId, int $branchId, Closure $change): mixed
    {
        return $this->quietly(fn () => DB::transaction(function () use ($storeId, $branchId, $change) {
            $branch = BranchPauses::lock($storeId, $branchId);
            if ($branch === null) {
                return null;
            }
            // Its own lock too: AccountEraser takes a number out without the branch's
            $settings = PartnerAlertSettings::query()->where('store_id', $storeId)->where('branch_id', $branchId)->lockForUpdate()->first()
                ?? new PartnerAlertSettings(['store_id' => $storeId, 'branch_id' => $branchId]);

            return $change($settings, $branch);
        }));
    }

    /**
     * AuditLogger masks what is under `phone` before it is written (AuditRedactor).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function record(string $action, Branch $branch, array $before, array $after): void
    {
        $this->audit->record($action, $branch, $before, $after, [], ['branch_id' => (int) $branch->id]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function quietly(Closure $work): mixed
    {
        try {
            return $work();
        } catch (QueryException $e) {
            // A deadlock keeps its answer (503 server_busy): ConcurrencyFailure knows it by these words
            throw new RuntimeException("A query of a branch's alarm settings failed: " . (ConcurrencyFailure::is($e) ? 'deadlock detected' : 'SQLSTATE ' . $e->getCode()));
        }
    }
}
