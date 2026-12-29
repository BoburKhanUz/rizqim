<?php

namespace App\Http\Controllers\Api\V1\PosHall;

use App\Domain\Pos\Kitchen\Tickets\KitchenTicketInbox;
use App\Enums\DeviceType;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The kitchen tickets no till printed itself, for the till that prints them (KitchenTicketInbox), with the terminal's
 * own token: its screen may be locked.
 */
#[Group('POS: hall orders')]
class PosKitchenTicketController extends Controller
{
    use ApiResponse;

    /**
     * Kitchen tickets waiting for this till
     *
     * Tickets of orders no till printed itself: a waiter's phone, an online order accepted anywhere, an order for later at
     * its kitchen time, a void or a moved table made elsewhere. `requests`: this till prints them now (it is the one the
     * station's printer belongs to, else the branch's printing till; at most 20 minutes old; also those it claimed and
     * did not confirm), oldest first, at most 20. `missed`: did not come out by themselves (older than 20 minutes, for 3
     * hours; or named to another till that has not taken them for 2 minutes): shown to the cashier, who prints them (the
     * same claim) or closes them. Each entry: `kind` (`sent`; `void`: "O'CHIRILDI"; `moved`: `note` is the table the
     * food was meant for), `station_id` (null: the general kitchen printer), `printer_id` and the till it is meant for,
     * `source_key` (the op_id of the relayed LAN operation it came from), `order_label` and `order_note` (an online
     * order), the order (as GET /pos/orders/{uuid}) and `item_ids`, its lines that are on the ticket. A till reads it on
     * start, after reconnecting, on `kitchen.ticket_requested` and every minute.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{requests: list<' . KitchenTicketInbox::ENTRY . '>, missed: list<' . KitchenTicketInbox::ENTRY . '>}}')]
    public function index(Request $request): JsonResponse
    {
        return $this->success(app(KitchenTicketInbox::class)->pending($this->till($request)));
    }

    /**
     * Take a kitchen ticket
     *
     * Before printing it. `claimed: true`: this till prints `ticket`, the entry as it is at this moment (a dish voided or
     * served meanwhile is not on it, the table is the present one). `false`: nothing to print (another till took it, the
     * order was cancelled, every dish is off it, or this till cannot reach the printer). The same till may take it again
     * until it confirms it. Unknown in this branch: 404 `request_not_found`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{request_id: string, claimed: bool, ticket: ' . KitchenTicketInbox::ENTRY . '|null}}')]
    #[HeaderParameter('Idempotency-Key', description: 'Optional and not needed: the same till gets the ticket again.', type: 'string')]
    public function claim(Request $request, string $requestId): JsonResponse
    {
        $result = app(KitchenTicketInbox::class)->claim($this->till($request), $requestId);

        return $result === null ? $this->unknown() : $this->success(['request_id' => strtolower($requestId)] + $result);
    }

    /**
     * Confirm a printed kitchen ticket
     *
     * The ticket is on paper: it leaves every till's lists. Repeating changes nothing. Unknown in this branch: 404
     * `request_not_found`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{request_id: string}}')]
    #[HeaderParameter('Idempotency-Key', description: 'Optional: confirming twice changes nothing.', type: 'string')]
    public function printed(Request $request, string $requestId): JsonResponse
    {
        return app(KitchenTicketInbox::class)->printed($this->till($request), $requestId) === null
            ? $this->unknown()
            : $this->success(['request_id' => strtolower($requestId)]);
    }

    /**
     * Close a kitchen ticket that did not print
     *
     * The cashier told the kitchen: it leaves the lists of every till unprinted. Repeating changes nothing. Unknown in
     * this branch: 404 `request_not_found`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{request_id: string}}')]
    #[HeaderParameter('Idempotency-Key', description: 'Optional: closing twice changes nothing.', type: 'string')]
    public function dismiss(Request $request, string $requestId): JsonResponse
    {
        return app(KitchenTicketInbox::class)->dismiss($this->till($request), $requestId) === null
            ? $this->unknown()
            : $this->success(['request_id' => strtolower($requestId)]);
    }

    private function unknown(): JsonResponse
    {
        return $this->error("Marka so'rovi topilmadi.", ['reason' => 'request_not_found'], 404);
    }

    private function till(Request $request): Device
    {
        $device = $request->user('device');
        abort_unless($device instanceof Device && $device->isTerminal(), 401);
        if ($device->type !== DeviceType::POS) {
            abort($this->error('Markani faqat kassa chop etadi.', ['reason' => 'till_required'], 403));
        }

        return $device;
    }
}
