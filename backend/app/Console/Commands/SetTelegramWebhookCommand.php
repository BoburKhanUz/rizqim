<?php

namespace App\Console\Commands;

use App\Domain\Agents\Agents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SetTelegramWebhookCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'telegram:set-webhook
        {--url= : Public HTTPS webhook URL (default: TELEGRAM_WEBHOOK_URL, else APP_URL + /api/v1/telegram/webhook)}
        {--if-configured : Do nothing (exit 0) when TELEGRAM_BOT_TOKEN is not set}
        {--bot= : agents: the bot of the field agents (AGENT_TELEGRAM_*, docs/AGENTS.md), with its menu button. Empty: the customers\' bot}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Register the bot webhook with Telegram, including the secret_token the webhook route requires';

    // The update types TelegramWebhookController handles
    private const ALLOWED_UPDATES = ['message', 'callback_query'];

    public function handle(): int
    {
        if (filled($this->option('bot'))) {
            if ($this->option('bot') !== 'agents') {
                $this->error("Bunday bot yo'q: {$this->option('bot')}. Faqat --bot=agents.");

                return self::FAILURE;
            }

            return $this->agentsBot();
        }

        $botToken = (string) config('services.telegram.bot_token');

        if ($botToken === '') {
            if ($this->option('if-configured')) {
                $this->line('TELEGRAM_BOT_TOKEN o\'rnatilmagan — webhook ro\'yxatdan o\'tkazilmadi.');

                return self::SUCCESS;
            }

            $this->error('TELEGRAM_BOT_TOKEN o\'rnatilmagan.');

            return self::FAILURE;
        }

        $secret = (string) config('services.telegram.webhook_secret');

        if (!preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secret)) {
            $this->error('TELEGRAM_WEBHOOK_SECRET bo\'sh yoki noto\'g\'ri: faqat A-Z, a-z, 0-9, "_" va "-" (1-256 belgi).');

            return self::FAILURE;
        }

        $url = (string) ($this->option('url')
            ?: config('telegram.webhook_url')
            ?: rtrim((string) config('app.url'), '/') . '/api/v1/telegram/webhook');

        if (!str_starts_with($url, 'https://')) {
            $this->error("Webhook URL HTTPS bo'lishi shart (TELEGRAM_WEBHOOK_URL ni o'rnating): {$url}");

            return self::FAILURE;
        }

        try {
            $response = Http::timeout(15)->post("https://api.telegram.org/bot{$botToken}/setWebhook", [
                'url' => $url,
                'secret_token' => $secret,
                'allowed_updates' => self::ALLOWED_UPDATES,
            ]);
        } catch (\Throwable $e) {
            // Connection errors embed the request URL, which contains the bot token
            $this->error('Telegram API ga ulanib bo\'lmadi: ' . str_replace($botToken, '***', $e->getMessage()));

            return self::FAILURE;
        }

        if (!$response->successful() || $response->json('ok') !== true) {
            $this->error('setWebhook rad etildi: ' . ($response->json('description') ?? 'HTTP ' . $response->status()));

            return self::FAILURE;
        }

        $this->info("Webhook o'rnatildi: {$url} (allowed_updates: " . implode(', ', self::ALLOWED_UPDATES) . ')');

        return self::SUCCESS;
    }

    /** The agents' bot: its webhook, the button beside the message field that opens the app, and what it says of itself. */
    private function agentsBot(): int
    {
        $token = trim((string) config('services.agent_telegram.bot_token'));
        if (!Agents::enabled() || $token === '') {
            $why = $token === '' ? "AGENT_TELEGRAM_BOT_TOKEN o'rnatilmagan" : "AGENTS_ENABLED yoqilmagan";
            if ($this->option('if-configured')) {
                $this->line("{$why} — agentlar botining webhook'i ro'yxatdan o'tkazilmadi.");

                return self::SUCCESS;
            }
            $this->error("{$why}.");

            return self::FAILURE;
        }
        $secret = (string) config('services.agent_telegram.webhook_secret');
        if (!preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secret)) {
            $this->error("AGENT_TELEGRAM_WEBHOOK_SECRET bo'sh yoki noto'g'ri: faqat A-Z, a-z, 0-9, \"_\" va \"-\" (1-256 belgi).");

            return self::FAILURE;
        }
        $url = (string) ($this->option('url') ?: $this->agentsWebhookUrl());
        $app = Agents::appUrl();
        if (!str_starts_with($url, 'https://') || $app === null) {
            $this->error("Webhook va ilova manzili HTTPS bo'lishi shart (APP_URL va TELEGRAM_WEBAPP_URL ni tekshiring): {$url}");

            return self::FAILURE;
        }

        $calls = [
            'setWebhook' => ['url' => $url, 'secret_token' => $secret, 'allowed_updates' => ['message']],
            'setChatMenuButton' => ['menu_button' => ['type' => 'web_app', 'text' => 'Ilova', 'web_app' => ['url' => $app]]],
            'setMyShortDescription' => ['short_description' => 'RIZQIM agentlari uchun ilova.'],
        ];
        foreach ($calls as $method => $params) {
            try {
                $response = Http::timeout(15)->post("https://api.telegram.org/bot{$token}/{$method}", $params);
            } catch (\Throwable $e) {
                $this->error("Telegram API ga ulanib bo'lmadi: " . str_replace($token, '***', $e->getMessage()));

                return self::FAILURE;
            }
            if (!$response->successful() || $response->json('ok') !== true) {
                $this->error("{$method} rad etildi: " . ($response->json('description') ?? 'HTTP ' . $response->status()));

                return self::FAILURE;
            }
        }
        $this->info("Agentlar boti tayyor. Webhook: {$url}, ilova: {$app}");

        return self::SUCCESS;
    }

    /** On the address the customers' webhook has, when it is given one of its own. */
    private function agentsWebhookUrl(): string
    {
        $customers = parse_url((string) config('telegram.webhook_url'));
        $root = is_array($customers) && isset($customers['scheme'], $customers['host'])
            ? "{$customers['scheme']}://{$customers['host']}" . (isset($customers['port']) ? ":{$customers['port']}" : '')
            : rtrim((string) config('app.url'), '/');

        return "{$root}/api/v1/telegram/agents/webhook";
    }
}
