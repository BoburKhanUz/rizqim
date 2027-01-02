<?php

namespace App\Domain\Agents;

use App\Support\Tenancy\TenantRls;

/**
 * RIZQIM's field agents (docs/AGENTS.md): the switch of the whole part (config/agents.php) and the one door to its tables.
 */
final class Agents
{
    /** The name of an agent's Sanctum token: made at every launch of the Mini App, kept nowhere on the phone */
    public const TOKEN = 'agents-app';

    public static function enabled(): bool
    {
        return (bool) config('agents.enabled', false);
    }

    /** Where the Mini App is: on the customers' address, /agents/. Null while that address is not set or is no https one. */
    public static function appUrl(): ?string
    {
        $parts = parse_url(trim((string) config('services.telegram.webapp_url')));
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            return null;
        }

        return 'https://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/agents/';
    }

    /**
     * The only way to `agents`, `agent_places` and `agent_place_events` from an agent's or a store's request: as the login role
     * (TenantRls::asApp), for the tenant role has no right on them. A transaction opened inside runs as the login role as a
     * whole. The models of a store stay shut all the same (TenantContext::closed(), StoreScope). Called from App\Domain\Agents
     * alone (TenantRlsInventoryTest).
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function rows(callable $work): mixed
    {
        return TenantRls::asApp($work);
    }
}
