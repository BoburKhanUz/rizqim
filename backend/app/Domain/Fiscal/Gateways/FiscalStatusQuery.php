<?php

namespace App\Domain\Fiscal\Gateways;

/**
 * A driver whose provider answers "do you have this receipt id": null from status() is then the provider's own word
 * that it does not. Another driver's null only means that it cannot tell (NullFiscalGateway, OfdMarketplaceGateway:
 * status() reads our own journal), and proves nothing (FiscalService::askProvider).
 *
 * status() of such a driver throws a FiscalGatewayException when the provider gave no answer, never null.
 */
interface FiscalStatusQuery extends FiscalGateway {}
