<?php

namespace App\Enums;

/**
 * T3 step 4 (docs/ANALYTICS_PLAN.md A.3): where a campaign's link is shown (campaigns.channel). A label for the
 * marketing screens; `landing` is also what the public site's `utm_campaign` links use.
 */
enum CampaignChannel: string
{
    case TELEGRAM_ADS = 'telegram_ads';
    case INSTAGRAM = 'instagram';
    case FLYER = 'flyer';
    case INFLUENCER = 'influencer';
    case STORE_QR = 'store_qr';
    case LANDING = 'landing';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::TELEGRAM_ADS => 'Telegram reklama',
            self::INSTAGRAM => 'Instagram',
            self::FLYER => 'Flayer',
            self::INFLUENCER => 'Bloger',
            self::STORE_QR => 'Restoran QR kodi',
            self::LANDING => 'Sayt',
            self::OTHER => 'Boshqa',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }
}
