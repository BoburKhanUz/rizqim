// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_pos_kitchen_tickets_response.dart';
import '../models/get_v1_pos_kitchen_tickets_silent_response.dart';
import '../models/post_v1_pos_kitchen_tickets_request_id_claim_response.dart';
import '../models/post_v1_pos_kitchen_tickets_request_id_dismiss_response.dart';
import '../models/post_v1_pos_kitchen_tickets_request_id_printed_response.dart';
import '../models/v1_pos_kitchen_tickets_request_id_claim_request_body.dart';

part 'pos_hall_orders_api.g.dart';

@RestApi()
abstract class PosHallOrdersApi {
  factory PosHallOrdersApi(Dio dio, {String? baseUrl}) = _PosHallOrdersApi;

  /// Kitchen tickets waiting for this till.
  ///
  /// Tickets of orders no till printed itself: a waiter's phone, an online order accepted anywhere, an order for later at.
  /// its kitchen time, a void or a moved table made elsewhere. `requests`: this till prints them now (it is the one the.
  /// station's printer belongs to, else the branch's printing till; at most 20 minutes old, or its food due less than 20.
  /// minutes ago or later; also those it claimed and did not confirm), oldest first, at most 20. `missed`: did not come out by themselves (older than 20 minutes, for 3.
  /// hours; named to another till that has not taken them for 2 minutes; or taken by another till that has not confirmed.
  /// them for a minute or is not paired any more, `taken_name`: whether they came out there is not known): shown to the.
  /// cashier, who prints them (the claim with `take_over`) or closes them. Each entry: `kind` (`sent`; `void`: "O'CHIRILDI"; `moved`: `note` is the table the.
  /// food was meant for), `station_id` (null: the general kitchen printer), `printer_id` and the till it is meant for,.
  /// `source_key` (what names the request it came from: the op_id of a synced operation, the Idempotency-Key of an online one), `order_label` and `order_note` (an online.
  /// order), the order (as GET /pos/orders/{uuid}) and `item_ids`, its lines that are on the ticket. A till reads it on.
  /// start, after reconnecting, on `kitchen.ticket_requested` and every minute.
  @GET('/v1/pos/kitchen-tickets')
  Future<GetV1PosKitchenTicketsResponse> posKitchenTicketIndex();

  /// Kitchen tickets nobody prints.
  ///
  /// For the people who send food without a printer of their own (the waiter's phone and browser, the panel): `silent`:.
  /// a kitchen ticket has waited for 2 minutes and no till took it, or the till that took it says nothing: "Marka.
  ///      * chiqmayapti: kassani tekshiring". `branches`: which ones and since when; empty while all is well, and again once.
  /// the tickets are printed or closed at a till (a ticket older than 3 hours is forgotten). Read once a minute. Needs.
  /// orders.view; `branch_id` defaults to the caller's (a terminal's) branch, or every branch of the store for someone.
  /// who works in all of them.
  ///
  /// [branchId] - The branch; defaults to the caller's branches.
  @GET('/v1/pos/kitchen-tickets/silent')
  Future<GetV1PosKitchenTicketsSilentResponse> posKitchenSilenceShow({
    @Query('branch_id') int? branchId,
  });

  /// Take a kitchen ticket.
  ///
  /// Before printing it. `claimed: true`: this till prints `ticket`, the entry as it is at this moment (a dish voided or.
  /// served meanwhile is not on it, the table is the present one). `false`: nothing to print (another till took it, the.
  /// order was cancelled, every dish is off it, or this till cannot reach the printer). The same till may take it again.
  /// until it confirms it. `take_over` (the cashier pressed "print" on a `missed` entry): also when another till took it.
  /// and has said nothing for a minute; that till then does not get it again. Unknown in this branch: 404.
  /// `request_not_found`.
  ///
  /// [idempotencyKey] - Optional and not needed: the same till gets the ticket again.
  @POST('/v1/pos/kitchen-tickets/{requestId}/claim')
  Future<PostV1PosKitchenTicketsRequestIdClaimResponse> posKitchenTicketClaim({
    @Path('requestId') required String requestId,
    @Header('Idempotency-Key') String? idempotencyKey,
    @Body() V1PosKitchenTicketsRequestIdClaimRequestBody? body,
  });

  /// Close a kitchen ticket that did not print.
  ///
  /// The cashier told the kitchen: it leaves the lists of every till unprinted. Repeating changes nothing. Unknown in.
  /// this branch: 404 `request_not_found`.
  ///
  /// [idempotencyKey] - Optional: closing twice changes nothing.
  @POST('/v1/pos/kitchen-tickets/{requestId}/dismiss')
  Future<PostV1PosKitchenTicketsRequestIdDismissResponse>
  posKitchenTicketDismiss({
    @Path('requestId') required String requestId,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Confirm a printed kitchen ticket.
  ///
  /// The ticket is on paper: it leaves every till's lists. Repeating changes nothing. Unknown in this branch: 404.
  /// `request_not_found`.
  ///
  /// [idempotencyKey] - Optional: confirming twice changes nothing.
  @POST('/v1/pos/kitchen-tickets/{requestId}/printed')
  Future<PostV1PosKitchenTicketsRequestIdPrintedResponse>
  posKitchenTicketPrinted({
    @Path('requestId') required String requestId,
    @Header('Idempotency-Key') String? idempotencyKey,
  });
}
