<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use App\Services\Fiscal\OfdStoreCard;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Wave F (step D): the owner's read-only card about RIZQIM's own receipts of online marketplace orders (the partner
 * web's fiscal page) — whether the store is switched on, its komitent registration and what in its data would stop a
 * receipt. The caller's own store only; nothing here can be changed by the owner (the RIZQIM team switches a store on,
 * docs/OPERATIONS.md section 43), and nobody is asked: the stored state and the last check the team ran.
 */
#[Group('Owner: fiscal')]
class OfdMarketplaceCardController extends ManagementController
{
    public const CARD = 'array{enabled: bool, ready: bool, commissioner_tin: string|null, komitent: ' . OfdStoreCard::KOMITENT . ', local: ' . OfdStoreCard::LOCAL . ', last_check: ' . OfdStoreCard::CHECK . '|null}';

    /**
     * OFD marketplace readiness (the store's card)
     *
     * `available` false (and `card` null) while RIZQIM's own marketplace receipts are switched off on the platform:
     * the page then shows nothing. Otherwise `card`: `enabled` (the RIZQIM team switched this store on), `ready` (new
     * online orders paid into the platform's account take RIZQIM's receipt), `commissioner_tin` (RIZQIM's TIN, which
     * the restaurant registers as its komissioner on my.soliq.uz), `komitent` (registered | manual | missing | null:
     * not checked yet, with a sentence), `local` (what the store's own data says: its TIN / PINFL — a PINFL masked —,
     * products and charges without an MXIK or a package code) and `last_check` (the last check the team ran against
     * the tax committee's catalogue: VAT payer status and MXIK / package code problems; null when none in 30 days).
     * Read-only. menu.view or settings.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{available: bool, card: ' . self::CARD . '|null}}')]
    public function show(Request $request, OfdReadiness $readiness, OfdStoreCard $card): JsonResponse
    {
        if (!OfdMarketplace::enabled()) {
            return $this->success(['available' => false, 'card' => null]);
        }

        $store = $this->currentStore($request);
        $report = $readiness->report($store);

        return $this->success(['available' => true, 'card' => [
            'enabled' => $report['enabled'],
            'ready' => $report['ready'],
            'commissioner_tin' => $report['commissioner_tin'],
            'komitent' => $report['komitent'],
            'local' => $card->local($store),
            'last_check' => $card->lastCheck($store),
        ]]);
    }
}
