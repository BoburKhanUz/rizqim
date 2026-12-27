<?php

namespace App\Domain\Partner\App;

use App\Domain\Pos\Releases\PosAppReleases;
use App\Enums\DeviceApp;

/**
 * Phase 8, H1 (docs/PHASE8_PLAN.md 3): which builds of the partner app there are, from the release registry the
 * operator keeps in the Boshqaruv markazi (PosAppReleases, app `partner`). The server only tells: an app below
 * `min_build` closes its own screens but the alarm and the orders, and no route refuses it (never a 426). `min_build`
 * is the highest minimum in force: one announced for later (`minimum_from`) takes nothing from the one before it. An
 * empty registry says nothing.
 */
final class AppVersionPolicy
{
    public function __construct(private readonly PosAppReleases $releases) {}

    /**
     * @return array{min_build: int|null, latest_build: int|null, update_url: string|null}
     */
    public function for(?string $platform): array
    {
        $platform = PosAppReleases::platformOf($platform ?? 'android');
        ['latest' => $latest, 'in_force' => $minimum] = $platform !== null
            ? $this->releases->rows(DeviceApp::PARTNER, $platform)
            : ['latest' => null, 'in_force' => null];

        return [
            'min_build' => $minimum !== null ? (int) $minimum->build : null,
            'latest_build' => $latest !== null ? (int) $latest->build : null,
            'update_url' => $latest !== null ? (string) $latest->file_url : null,
        ];
    }
}
