// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_pos_sync_errors_response.dart';
import '../models/get_v1_pos_sync_status_response.dart';
import '../models/post_v1_pos_sync_errors_op_id_resolve_response.dart';
import '../models/post_v1_pos_sync_payments_payment_attach_response.dart';
import '../models/post_v1_pos_sync_payments_payment_refund_response.dart';
import '../models/post_v1_pos_sync_response.dart';
import '../models/v1_pos_sync_errors_op_id_resolve_request_body.dart';
import '../models/v1_pos_sync_payments_payment_attach_request_body.dart';
import '../models/v1_pos_sync_payments_payment_refund_request_body.dart';
import '../models/v1_pos_sync_request_body.dart';

part 'pos_sync_api.g.dart';

@RestApi()
abstract class PosSyncApi {
  factory PosSyncApi(Dio dio, {String? baseUrl}) = _PosSyncApi;

  /// Send the offline queue.
  ///
  /// Up to 50 operations of this till in its `seq` order, each with a new `op_id` (UUID; the same one when sent again:.
  /// it is applied once), `type` (order.open, order.round, order.send, order.void, order.served, bill.create, bill.pay,.
  /// order.close), `occurred_at` (the device's clock), `staff_id` (who did it: signed in on this till before the.
  /// outage, with the permission) and `payload`. Each result: `status` applied | conflict (applied, but a manager.
  /// should look: oversold, payment on a cancelled order, amount mismatch, stale menu, a taken room, a device price the.
  /// dish never had — `offline_price_mismatch`, the server's price applied) | rejected (not applied: "Sinxronlash.
  ///      * xatolari"; `invalid_payload` for content the server cannot store), `reason`, `message` and `refs` (the server's.
  /// order uuid and version, local number, line ids, bill and payment uuids, flags). `sent_at` (the device's clock now).
  /// gives the clock skew: more than 5 minutes is `clock_warning` (and corrects the operations' times, kept within the.
  /// last 48 hours). A till that already goes by the server's time sends `clock_offset_seconds` (`sent_at` minus the.
  /// tablet's own clock): `clock_skew_seconds` and the correction stay those of `sent_at`, while `clock_warning` and.
  /// the device's `clock_skew_seconds` are the tablet's real difference (skew + offset). `stopped_at`: a temporary database failure only. `queue` (size, oldest_at) is what is still in the device's queue including.
  /// this batch: the shift does not close while it is not empty. Only a POS terminal's own token.
  /// P6 local bridge (docs/POS_SPEC.md §5.5): the branch's hub also sends what it took over the LAN from the waiters'.
  /// phones and the KDS, each with `origin_device` (that terminal's uuid; the staff member signed in there); types.
  /// kitchen.bump, kitchen.recall, kitchen.assembled and bill.request too. A relay from a till that is not the hub, an.
  /// origin outside the branch or a money operation is rejected (relay_not_hub, origin_unknown, origin_wrong_branch,.
  /// origin_revoked, relay_not_allowed).
  /// Wave M5 S3 (signed queue): when `GET /pos/bootstrap` says `offline.signing: true`, a till that holds a queue.
  /// signing key (the pairing answer's `sync_key`, or `POST /terminal/sync-key`) sends each operation as `{signed,.
  /// mac, prev, kid}` instead: `signed` is the operation above as JSON text, exactly the bytes written to the journal;.
  /// `mac` = HMAC-SHA256(key, prev || signed) and `prev` the mac of the operation before it (64 hex characters; the.
  /// first one under a key: HMAC-SHA256(key, "rizqim-sync/v1/" + the device uuid)); `kid` the key's number. The.
  /// server verifies the bytes, then reads the operation from them. The answer is the same; what the signature was.
  /// worth is kept with the operation and answered as `sig_status` (ok, missing, bad, chain_gap). A signature never.
  /// refuses the batch, and the unsigned shape is still taken. In a store whose owner turned enforce on.
  /// (`PUT /owner/pos/sync-signing`) an unsigned or badly signed operation is still applied and answered as a.
  /// conflict `signature_invalid` (a sale is never dropped); only a concession is refused: `order.discount`.
  /// (rejected `discount_not_allowed`, `refs.cause: signature_invalid`) and `order.void` (rejected.
  /// `signature_invalid`). A payment is recorded and answered as a conflict `payment_unverified`, and an operation.
  /// after a lost one (`chain_gap`) is applied and answered as a conflict.
  /// A signed element whose text does not hold a usable operation never refuses the batch (the till's queue would.
  /// stop behind it): when its `op_id` and `seq` can be read it is recorded and answered in `results` as rejected.
  /// `invalid_payload` (an unknown `type`: `type_unknown`); when they cannot, or they belong to another operation,.
  /// nothing is recorded and it is answered in `unreadable` with its place in the batch (`index`, from 0): the till.
  /// takes that line off its queue. `mac`, `prev` and `kid` of the wrong kind make an operation `bad`, nothing.
  /// more; `kid` may be a number written as text. The signed shape needs a JSON body (`Content-Type:.
  /// application/json`): in any other body the server no longer has the signed bytes and records the operation.
  /// `bad`. An unsigned element that is malformed is still a 422 for the batch, as before.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/sync')
  Future<PostV1PosSyncResponse> posSyncStore({
    @Body() required V1PosSyncRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Sync errors ("Sinxronlash xatolari").
  ///
  /// Offline operations of the caller's branch (or `branch_id`) that a manager should look at: rejected (not applied).
  /// and conflicting (applied with a difference), not resolved yet; `all=1` resolved ones too; `device` (uuid) one.
  /// till. Newest first, 50 per page. Needs orders.view.
  ///
  /// [device] - A till uuid.
  ///
  /// [all] - Resolved and dismissed ones too.
  @GET('/v1/pos/sync/errors')
  Future<GetV1PosSyncErrorsResponse> posSyncErrors({
    @Query('branch_id') int? branchId,
    @Query('device') String? device,
    @Query('all') bool? all,
    @Query('page') int? page,
  });

  /// Resolve or dismiss a sync error.
  ///
  /// The manager settled it by hand (`resolution: resolved`, e.g. entered the round again, refunded the guest) or.
  /// there is nothing to do (`dismissed`), with an optional `note`. A resolved rejected operation no longer keeps its.
  /// till's shift from closing. Repeating it changes nothing. Needs orders.cancel (owner, manager).
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/sync/errors/{opId}/resolve')
  Future<PostV1PosSyncErrorsOpIdResolveResponse> posSyncResolve({
    @Path('opId') required String opId,
    @Body() required V1PosSyncErrorsOpIdResolveRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Attach an unallocated payment to a bill.
  ///
  /// Money a till took offline that could not go onto its bill at sync (a sync error `payment_unallocated`,.
  /// `staff_unverified`, `payment_unverified`; its payments are in `unallocated_payments` of GET /pos/sync/errors) is.
  /// put onto a bill of its order: `bill_uuid` (an open bill of the order), else the order's one open bill, else a.
  /// new single bill. A covered bill gets its receipt and the order closes as after any payment; a smaller payment.
  /// leaves `bill.due` to be paid at the till; a larger one is split and the rest comes back as `remainder`, still.
  /// unallocated (give it back with POST /pos/sync/payments/{uuid}/refund). The drawer's cash does not move: it was.
  /// counted when the payment was recorded. Repeating it changes nothing. 409 `order_closed` (closed or cancelled:.
  /// refund it instead), 422 `bill_required` with `bills` (several open bills: name one), 409 `payment_refunded`.
  /// Needs orders.cancel (owner, manager).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/sync/payments/{payment}/attach')
  Future<PostV1PosSyncPaymentsPaymentAttachResponse> posSyncAttachPayment({
    @Path('payment') required String payment,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() V1PosSyncPaymentsPaymentAttachRequestBody? body,
  });

  /// Refund an unallocated payment.
  ///
  /// The whole unallocated payment goes back to the guest as it came: cash from an open shift's drawer (`shift_uuid`,.
  /// else the caller's till's shift, else the shift of the till that took it; 409 `shift_not_open` when none is.
  /// open, 409 `not_enough_cash`), a card payment reversed on the bank terminal. No fiscal refund receipt: no sale.
  /// receipt was issued for money that is on no bill. The payment becomes `refunded`; an order with no other payment.
  /// can then be cancelled. Repeating it answers the same refund. 422 `payment_allocated`: a payment on a bill is.
  /// refunded with POST /pos/refunds. Needs pos.refund (owner, manager).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/sync/payments/{payment}/refund')
  Future<PostV1PosSyncPaymentsPaymentRefundResponse> posSyncRefundPayment({
    @Path('payment') required String payment,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosSyncPaymentsPaymentRefundRequestBody body,
  });

  /// Sync status of this till.
  ///
  /// What the server holds for this till: the last `seq` it received, what the till last said about its queue, the.
  /// clock skew, and its operations that need a manager (rejected or conflicting, not resolved yet; newest first, at.
  /// most 100). `queue_size` / `oldest_at` (optional) report the queue now (0 after it drained). Only a POS terminal's.
  /// own token.
  ///
  /// [queueSize] - Operations still in the device queue now.
  ///
  /// [oldestAt] - When the oldest of them happened (device clock).
  @GET('/v1/pos/sync/status')
  Future<GetV1PosSyncStatusResponse> posSyncStatus({
    @Query('queue_size') int? queueSize,
    @Query('oldest_at') String? oldestAt,
  });
}
