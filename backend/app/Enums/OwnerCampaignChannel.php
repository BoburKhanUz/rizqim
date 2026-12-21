<?php

namespace App\Enums;

/**
 * T3 step 21: the channels a store may pick for its own campaigns (a subset of CampaignChannel: no Telegram ads and no
 * public-site campaigns, which are RIZQIM's).
 */
enum OwnerCampaignChannel: string
{
    case STORE_QR = 'store_qr';
    case INSTAGRAM = 'instagram';
    case FLYER = 'flyer';
    case INFLUENCER = 'influencer';
    case OTHER = 'other';
}
