<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Domain\Pos\Setup\PosBootstrapContributor;
use App\Models\Branch;
use App\Models\Device;
use App\Models\User;

/**
 * The `kitchen_output` section of GET /pos/bootstrap: where each station's dishes come out (KitchenOutput).
 */
final class KitchenOutputBootstrapSection implements PosBootstrapContributor
{
    public const SECTION = KitchenOutput::SHAPE;

    public function __construct(
        private readonly KitchenOutput $output,
    ) {}

    /**
     * @return array{kitchen_output: array<string, mixed>}
     */
    public function contribute(User $user, Branch $branch, ?Device $device): array
    {
        return ['kitchen_output' => $this->output->of($branch)];
    }
}
