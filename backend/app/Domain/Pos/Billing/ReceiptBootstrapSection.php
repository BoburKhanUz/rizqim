<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\Gateways\FiscalGatewayManager;
use App\Domain\Pos\Setup\PosBootstrapContributor;
use App\Domain\Receipts\SellerDetails;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Store;
use App\Models\User;

/**
 * The `receipt` section of GET /pos/bootstrap: whether a sale paid now on this till gets a receipt with legal force (the
 * till then always prints it in full), and the seller the full receipt names: the store's legal name and STIR
 * (SellerDetails: never a sole proprietor's 14-digit personal number). A branch has no legal details of its own.
 */
final class ReceiptBootstrapSection implements PosBootstrapContributor
{
    public const SECTION = 'array{fiscal: bool, legal_name: string|null, tin: string|null}';

    public function __construct(
        private readonly FiscalGatewayManager $gateways,
    ) {}

    /**
     * @return array{receipt: array{fiscal: bool, legal_name: string|null, tin: string|null}}
     */
    public function contribute(User $user, Branch $branch, ?Device $device): array
    {
        $store = $branch->store;
        $seller = $store instanceof Store ? SellerDetails::of($store) : null;

        return ['receipt' => [
            'fiscal' => $store instanceof Store && $this->gateways->issuesFiscal($store, $device),
            'legal_name' => $seller['legal_name'] ?? null,
            'tin' => $seller['tin'] ?? null,
        ]];
    }
}
