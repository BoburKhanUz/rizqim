<?php

namespace App\Http\Controllers\Api\V1\PosHall;

use App\Domain\Pos\Kitchen\Tickets\KitchenTicketInbox;
use App\Enums\Permission;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('POS: hall orders')]
class PosKitchenSilenceController extends PosHallController
{
    /**
     * Kitchen tickets nobody prints
     *
     * For the people who send food without a printer of their own (the waiter's phone and browser, the panel): `silent`:
     * a kitchen ticket has waited for 2 minutes and no till took it, or the till that took it says nothing: "Marka
     * chiqmayapti: kassani tekshiring". `branches`: which ones and since when; empty while all is well, and again once
     * the tickets are printed or closed at a till (a ticket older than 3 hours is forgotten). Read once a minute. Needs
     * orders.view; `branch_id` defaults to the caller's (a terminal's) branch, or every branch of the store for someone
     * who works in all of them.
     */
    #[QueryParameter('branch_id', description: "The branch; defaults to the caller's branches.", type: 'int')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{silent: bool, branches: list<array{id: int, name: string, since: string}>}}')]
    public function show(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $request->validate(['branch_id' => 'nullable|integer|min:1']);
        $ids = $request->filled('branch_id') ? [(int) $this->branchFor($request, $user, Permission::ORDERS_VIEW)->id] : $this->scope->branchIds($user);
        $branches = app(KitchenTicketInbox::class)->silent((int) $user->store_id, $ids);

        return $this->success(['silent' => $branches !== [], 'branches' => $branches]);
    }
}
