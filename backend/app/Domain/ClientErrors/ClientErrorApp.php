<?php

namespace App\Domain\ClientErrors;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md A.3): the apps that report their errors (client_error_groups.app).
 */
enum ClientErrorApp: string
{
    case PARTNER_WEB = 'partner_web';
    case PLATFORM_ADMIN = 'platform_admin';
    case MINIAPP = 'miniapp';
    case POS_CASHIER = 'pos_cashier';
    case POS_WAITER = 'pos_waiter';
    case POS_KDS = 'pos_kds';
    case POS_DISPLAY = 'pos_display';
    /**
     * Phase 7: the courier app. It reports with the courier's own token through POST /client-errors, like the web
     * apps (it has no terminal token, so never through POST /pos/client-errors).
     */
    case COURIER = 'courier';
    /** Phase 8: the partner's mobile app, with the person's own token through POST /client-errors, as COURIER. */
    case PARTNER_MOBILE = 'partner_mobile';

    public function label(): string
    {
        return match ($this) {
            self::PARTNER_WEB => 'Hamkor paneli',
            self::PLATFORM_ADMIN => 'Boshqaruv markazi',
            self::MINIAPP => 'Mini App',
            self::POS_CASHIER => 'Kassa',
            self::POS_WAITER => 'Ofitsiant',
            self::POS_KDS => 'Oshxona ekrani',
            self::POS_DISPLAY => 'Mijoz ekrani',
            self::COURIER => 'Kuryer ilovasi',
            self::PARTNER_MOBILE => 'Hamkor ilovasi',
        };
    }

    /** A POS app: reports with its terminal token (POST /pos/client-errors), never through the web endpoint */
    public function isPos(): bool
    {
        return in_array($this, [self::POS_CASHIER, self::POS_WAITER, self::POS_KDS, self::POS_DISPLAY], true);
    }

    /**
     * @return list<self>
     */
    public static function web(): array
    {
        return array_values(array_filter(self::cases(), fn (self $app) => !$app->isPos()));
    }

    /**
     * @return list<self>
     */
    public static function pos(): array
    {
        return array_values(array_filter(self::cases(), fn (self $app) => $app->isPos()));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $app) => $app->value, self::cases());
    }
}
