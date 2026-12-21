<?php

namespace App\Services\Admin\Marketing;

use App\Domain\Analytics\StartParam;
use App\Enums\CampaignLinkTarget;
use App\Models\Campaign;
use Illuminate\Support\Facades\Log;

/**
 * T3 steps 4 and 21: the links a campaign or a store is shared by.
 *
 * - miniapp: opens the Mini App directly. `https://t.me/<bot>/<short>?startapp=<param>` when the Mini App has a short
 *   name (TELEGRAM_MINIAPP_SHORT_NAME), else `https://t.me/<bot>?startapp=<param>`, which works only when the bot's
 *   Main Mini App is set in BotFather (docs/OPERATIONS.md). Telegram signs the parameter into initData, which is
 *   what attribution reads.
 * - bot: `https://t.me/<bot>?start=<param>` opens the chat with the bot; attribution goes through the parked row
 *   (pending_attributions). Always works.
 * - landing (campaigns only): the public site with utm parameters; its "open in Telegram" buttons become the bot link.
 *
 * The parameter is `c_<code>` for a campaign and `s_<uuid>` for a store's own link; both fit Telegram's 64 characters.
 * Every link is null while TELEGRAM_BOT_USERNAME is not configured. A TELEGRAM_MINIAPP_SHORT_NAME Telegram would not
 * accept (not 3-64 of letters, digits and `_`) is left out of the link, as if it was not set, and said in the log
 * once per process and value (docs/OPERATIONS.md 38).
 */
final class CampaignLinks
{
    /** The invalid short name already warned about (a long-lived worker says it once) */
    private static ?string $warnedShortName = null;

    /**
     * @return array{miniapp: string|null, bot: string|null, landing: string}
     */
    public function forCampaign(Campaign $campaign): array
    {
        $param = StartParam::forCampaign((string) $campaign->code);

        return [
            'miniapp' => $this->miniApp($param),
            'bot' => $this->bot($param),
            'landing' => $this->landing($campaign),
        ];
    }

    /**
     * A store's own customer link (`s_<uuid>`).
     *
     * @return array{miniapp: string|null, bot: string|null}
     */
    public function forStore(string $storeUuid): array
    {
        $param = StartParam::forStore($storeUuid);

        return ['miniapp' => $this->miniApp($param), 'bot' => $this->bot($param)];
    }

    public function target(Campaign $campaign, CampaignLinkTarget $target): ?string
    {
        return $this->forCampaign($campaign)[$target->value];
    }

    public function miniApp(string $param): ?string
    {
        $bot = $this->botUsername();
        if ($bot === null) {
            return null;
        }
        $short = trim((string) config('services.telegram.miniapp_short_name'), " /\t\n");
        if ($short !== '' && preg_match('/^[A-Za-z0-9_]{3,64}$/', $short) !== 1) {
            if (self::$warnedShortName !== $short) {
                self::$warnedShortName = $short;
                Log::warning('TELEGRAM_MINIAPP_SHORT_NAME is not a valid Mini App short name (3-64 letters, digits or "_"): it is ignored and Mini App links are built without it.');
            }
            $short = '';
        }
        $short = $short !== '' ? '/' . $short : '';

        return 'https://t.me/' . $bot . $short . '?startapp=' . $param;
    }

    public function bot(string $param): ?string
    {
        $bot = $this->botUsername();

        return $bot === null ? null : 'https://t.me/' . $bot . '?start=' . $param;
    }

    private function landing(Campaign $campaign): string
    {
        // An empty SITE_URL= line still means the public site, never a relative link
        $base = rtrim((string) (config('services.site.url') ?: 'https://rizqim.uz'), '/');

        return $base . '/?' . http_build_query([
            'utm_source' => $campaign->channel->value,
            'utm_medium' => 'campaign',
            'utm_campaign' => (string) $campaign->code,
        ]);
    }

    private function botUsername(): ?string
    {
        $bot = ltrim(trim((string) config('services.telegram.bot_username')), '@');

        return preg_match('/^[A-Za-z0-9_]{3,64}$/', $bot) === 1 ? $bot : null;
    }
}
