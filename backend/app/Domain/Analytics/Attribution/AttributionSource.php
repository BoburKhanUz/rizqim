<?php

namespace App\Domain\Analytics\Attribution;

/**
 * T3 step 4: where the account that got a user_attributions row was created (user_attributions.source): the Mini App
 * sign-in (POST /auth/telegram) or the bot's contact share. "Came from the public site" is a campaign's channel, not a
 * source: the server cannot tell a site click from any other bot /start.
 */
enum AttributionSource: int
{
    case MINIAPP = 1;
    case BOT = 2;
}
