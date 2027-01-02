<?php

namespace App\Domain\Agents\People;

use Illuminate\Support\Str;

/** The one-time link an agent joins by (t.me/<bot>?startapp=i_<token>): only its hash is stored, and the link is shown once. */
final class AgentInvitation
{
    private const PREFIX = 'i_';

    private function __construct(public readonly string $token) {}

    public static function make(): self
    {
        return new self(Str::random(40));
    }

    /** From the start parameter Telegram signed; null: this launch is not by an invitation. */
    public static function fromStart(?string $startParam): ?self
    {
        return preg_match('/^' . self::PREFIX . '([A-Za-z0-9]{40})$/D', (string) $startParam, $found) === 1 ? new self($found[1]) : null;
    }

    public function link(): string
    {
        return 'https://t.me/' . config('services.agent_telegram.bot_username') . '?startapp=' . self::PREFIX . $this->token;
    }

    public function hash(): string
    {
        return hash('sha256', $this->token);
    }

    /**
     * @return array{invite_hash: string, invite_expires_at: \Illuminate\Support\Carbon}
     */
    public function columns(): array
    {
        return ['invite_hash' => $this->hash(), 'invite_expires_at' => now()->addHours((int) config('agents.invite_hours'))];
    }

    /** The SMS to the agent's own phone */
    public function sms(): string
    {
        return 'RIZQIM: siz agentlikka taklif qilindingiz. Havola bir marta ishlaydi, uni hech kimga bermang: ' . $this->link();
    }
}
