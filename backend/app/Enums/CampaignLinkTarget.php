<?php

namespace App\Enums;

/** T3 step 4: which of a campaign's links a QR code is drawn for (CampaignLinks). */
enum CampaignLinkTarget: string
{
    case MINIAPP = 'miniapp';
    case BOT = 'bot';
    case LANDING = 'landing';
}
