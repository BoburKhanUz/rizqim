<?php

namespace App\Domain\Pos\Kitchen;

use App\Domain\Pos\Contracts\AssemblyTracker;
use App\Domain\Pos\Kitchen\Tickets\KitchenOutputBootstrapSection;
use App\Domain\Pos\Kitchen\Tickets\KitchenTicketOrigin;
use App\Domain\Pos\Setup\PosBootstrap;
use Illuminate\Support\ServiceProvider;

/**
 * P6-33 (KDS v2): binds the AssemblyTracker contract the order core asks (the expo station, module `kds_expo`). A new
 * instance per resolve: what it reads is kept for that one change or ticket listing only.
 */
class KdsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AssemblyTracker::class, KitchenAssembly::class);

        // L review 2 #1: who printed a change's kitchen tickets itself (the offline queue says it for its operations), and
        // where each station's dishes come out
        $this->app->scoped(KitchenTicketOrigin::class);
        $this->app->tag([KitchenOutputBootstrapSection::class], PosBootstrap::CONTRIBUTORS);
    }
}
