<?php

namespace App\Domain\Fiscal\Ofd;

/**
 * Wave F: the settings of RIZQIM's marketplace receipts (config('fiscal.ofd_marketplace')), read in one place.
 * The master switch is OFF by default: nothing routes an order here until it is on.
 */
final class OfdMarketplace
{
    /** The fiscal driver name (config('fiscal.platform_drivers'), fiscal_receipts.driver) */
    public const DRIVER = 'ofd_marketplace';

    public const ENV_EMULATOR = 'emulator';

    public const ENV_TEST = 'test';

    public const ENV_PRODUCTION = 'production';

    public const ENVIRONMENTS = [self::ENV_EMULATOR, self::ENV_TEST, self::ENV_PRODUCTION];

    /** ReceiptSeq is at most this for one VFM (TI 4.2): past it a new certificate is needed */
    public const MAX_RECEIPT_SEQ = 999_999_999_999;

    public static function enabled(): bool
    {
        return (bool) config('fiscal.ofd_marketplace.enabled', false);
    }

    /**
     * The configured environment; anything unknown counts as the emulator (never as production).
     */
    public static function environment(): string
    {
        $environment = (string) config('fiscal.ofd_marketplace.environment', self::ENV_EMULATOR);

        return in_array($environment, self::ENVIRONMENTS, true) ? $environment : self::ENV_EMULATOR;
    }

    /**
     * Only production receipts have legal force; the others are stored as non_fiscal.
     */
    public static function isFiscal(string $environment): bool
    {
        return $environment === self::ENV_PRODUCTION;
    }

    public static function timezone(): string
    {
        return (string) config('fiscal.ofd_marketplace.timezone', 'Asia/Tashkent');
    }

    public static function keyDir(): string
    {
        return rtrim((string) config('fiscal.ofd_marketplace.key_dir', '/run/secrets/ofd'), '/');
    }

    /**
     * @return list<string>
     */
    public static function methods(): array
    {
        return array_values(array_map('strval', (array) config('fiscal.ofd_marketplace.methods', [])));
    }
}
