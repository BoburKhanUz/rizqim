<?php

namespace App\Domain\CustomerApp\Identity;

use Illuminate\Support\ServiceProvider;

/**
 * Phase 9, C0-S1: the console commands of the customer app's accounts (customer-app:prune, customer:change-phone).
 * Registered in bootstrap/providers.php; the daily schedule of customer-app:prune is wired by C0-I1.
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->commands([Console\PruneCustomerApp::class, Console\ChangeCustomerPhone::class]);
    }
}
