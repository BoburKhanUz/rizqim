<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use Illuminate\Support\Facades\Cache;

/**
 * The helper APIs' data (spec 7-10): commitents of a commission agent, VAT payer status, MXIK codes. Empty until a
 * test or a staging rehearsal fills it; kept in the default cache store.
 */
class EmulatorDirectory
{
    public const TOKEN = 'ofd-emulator-token';

    private const PREFIX = 'ofd-emulator:directory:';

    private const TTL_SECONDS = 2_592_000;

    private const NEVER_DELETED = '4000-01-01 00:00:00.0';

    /**
     * Registers a commitent (a restaurant: TIN, 9 digits, or PINFL, 14) of the commission agent $agentTin.
     * Dates are Y-m-d.
     */
    public function addCommitent(
        string $agentTin,
        string $commitent,
        string $from = '2020-01-01',
        string $until = '2035-12-31',
        ?string $deletedOn = null,
    ): void {
        $pinfl = strlen($commitent) === 14;
        $rows = $this->commitents($agentTin);
        $rows[] = [
            'tin' => $pinfl ? null : $commitent,
            'companyName' => 'Emulator commitent ' . $commitent,
            'contractBeginDate' => "{$from} 00:00:00.0",
            'contractEndDate' => "{$until} 00:00:00.0",
            'deletedDate' => $deletedOn === null ? self::NEVER_DELETED : "{$deletedOn} 00:00:00.0",
            'pinfl' => $pinfl ? $commitent : null,
            'subCommissionId' => null,
        ];
        Cache::put(self::PREFIX . "commitents:{$agentTin}", $rows, self::TTL_SECONDS);
    }

    /** @return list<array<string, string|null>> */
    public function commitents(string $agentTin): array
    {
        return Cache::get(self::PREFIX . "commitents:{$agentTin}", []);
    }

    public function setVatPayer(string $tinOrPinfl, bool $payer): void
    {
        Cache::put(self::PREFIX . "vat:{$tinOrPinfl}", $payer, self::TTL_SECONDS);
    }

    public function isVatPayer(string $tinOrPinfl): bool
    {
        return (bool) Cache::get(self::PREFIX . "vat:{$tinOrPinfl}", false);
    }

    /** @param  list<int|string>  $packageCodes */
    public function addMxik(string $code, string $name = 'Emulator product', array $packageCodes = []): void
    {
        Cache::put(self::PREFIX . "mxik:{$code}", [
            'mxik' => $code,
            'name' => $name,
            'description' => null,
            'internalCode' => null,
            'label' => 0,
            'usePackage' => $packageCodes === [] ? 0 : 1,
            'createdAt' => 1_700_000_000_000,
            'updateAt' => 1_700_000_000_000,
            'packages' => array_map(fn ($package) => [
                'code' => (int) $package,
                'mxikCode' => $code,
                'nameUz' => 'dona',
                'packageType' => '1',
                'nameRu' => 'шт',
                'nameLat' => 'dona',
            ], $packageCodes),
        ], self::TTL_SECONDS);
    }

    /** The code was replaced: the history of $old now answers with $new. */
    public function changeMxik(string $old, string $new): void
    {
        Cache::put(self::PREFIX . "history:{$old}", $new, self::TTL_SECONDS);
    }

    /** @return array<string, mixed>|null */
    public function mxik(string $code): ?array
    {
        return Cache::get(self::PREFIX . "mxik:{$code}");
    }

    public function replacementOf(string $code): ?string
    {
        return Cache::get(self::PREFIX . "history:{$code}");
    }
}
