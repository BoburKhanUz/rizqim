// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_orders_uuid_tracking_response.dart';
import '../models/get_v1_stores_store_branches_branch_pickup_slots_response.dart';
import '../models/post_v1_orders_preview_response.dart';
import '../models/post_v1_orders_response.dart';
import '../models/post_v1_orders_uuid_assign_courier_response.dart';
import '../models/post_v1_orders_uuid_cancel_response.dart';
import '../models/post_v1_orders_uuid_complete_response.dart';
import '../models/post_v1_orders_uuid_payment_link_response.dart';
import '../models/post_v1_orders_uuid_status_response.dart';
import '../models/scope.dart';
import '../models/v1_orders_preview_request_body.dart';
import '../models/v1_orders_request_body.dart';
import '../models/v1_orders_uuid_assign_courier_request_body.dart';
import '../models/v1_orders_uuid_cancel_request_body.dart';
import '../models/v1_orders_uuid_complete_request_body.dart';
import '../models/v1_orders_uuid_status_request_body.dart';

part 'orders_api.g.dart';

@RestApi()
abstract class OrdersApi {
  factory OrdersApi(Dio dio, {String? baseUrl}) = _OrdersApi;

  /// List orders.
  ///
  /// The orders the user may see: a customer's own, a courier's deliveries, the store's (owner) or the branch's.
  /// (manager), newest first, with the relations the apps show. Without `scope`: every order, unpaginated (kept for.
  /// app versions from before scopes). `scope=active`: the orders still in progress (at most 200; `meta.truncated`.
  /// says more exist). `scope=history`: finished orders (delivered, canceled, rejected, refunded), keyset-paginated:.
  /// send `meta.next_cursor` back as `cursor` until it is null.
  ///
  /// Wave P (receipts): a customer's own orders (the customer role only) also carry `seller` ({legal_name, tin (a.
  /// 9-digit STIR or null), legal_address, phone, complaint_contact}: the seller when the order was placed, or the.
  /// store's current details for an older order) and `receipts` (list of {uuid, type: sale|refund, status:.
  /// ready|pending|unavailable, provider, url, issued_at}; `url` only ever an https ofd.soliq.uz link) and `refund`.
  /// (owner decision 4: {refund_by: store_own_account, returned: bool} when a refund of money paid into the.
  /// restaurant's own account was recorded — the restaurant gives it back, `returned` once the provider shows it back.
  /// or a RIZQIM team member recorded the restaurant's refund — else null). Staff lists (floor staff's own till orders included) do not.
  ///
  /// Wave X (X8): with a courier's token every order holds only `id`, `uuid`, `short_code`, `status`,.
  /// `payment_status`, `payment_method`, `order_type`, `type`, `currency`, `total_price`, `delivery_price`, `notes`,.
  /// `address`, `shipping_address` ({address, latitude, longitude, apartment, floor}), `branch_id`, `courier_id`,.
  /// `created_at`, `updated_at`, `items` ({id, product_name, variant_name, quantity, unit}; voided lines left out),.
  /// `user` ({name, phone}) and `branch` ({id, name, address, phone, latitude, longitude}). Once the order is.
  /// finished (delivered, canceled, rejected, refunded) `user.phone`, `address`, `shipping_address` and `notes` are.
  /// null. The same shape answers a courier's POST /orders/{uuid}/status and /complete.
  ///
  /// Wave X round 2 (R4): with a customer's token every order is the `CustomerOrderResource` schema (the answer of.
  /// POST /orders/{uuid}/cancel): what the order screens show, with `seller`, `receipts` and `refund`; no commission,.
  /// settlement, staff or till columns and no menu rows behind the lines (`items.*.variant`). With an owner's or a.
  /// manager's token `user` and `courier` are {id, name, phone} and `manager` is {id, name}, never a whole users row.
  /// The documented item type stays `Order` (the owner's and manager's shape): the three role shapes share one route.
  ///
  /// [scope] - Omit for the full legacy list.
  ///
  /// [perPage] - Only with `scope=history`: page size, 1-50 (larger values are capped at 50).
  ///
  /// [cursor] - Only with `scope=history`: `meta.next_cursor` of the previous page.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/orders')
  Future<dynamic> orderIndex({
    @Query('per_page') int? perPage = 20,
    @Query('scope') Scope? scope,
    @Query('cursor') String? cursor,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Place an order (checkout).
  ///
  /// Prices, stock, the promo code and the delivery fee are checked on the server. `payment_url` is set for online.
  /// payment methods (Click, Payme, Paylov): open it to pay; the order is cancelled when it stays unpaid (a Paylov payment.
  /// still being confirmed with Paylov is never cancelled as unpaid). 400 with the reason.
  /// when the order cannot be placed (store closed, item unavailable, minimum not reached...).
  ///
  /// P1-21 (docs/MENU.md): `items.*.quantity` may be a fraction for items sold by weight (kg/l, at least.
  /// `min_quantity`, in `quantity_step` steps); `items.*.modifiers` lists the chosen modifiers as uuids or.
  /// `{id: uuid, quantity}`; prices always come from the server. 422 when a modifier rule is broken, the item is on.
  /// the branch's stop-list, its batch is sold out ("tugadi") or it is hidden on the channel. The channel is decided by.
  /// the server from the sign-in (P1-34): `mobile` for a token of a customer mobile app device, else `telegram`; a.
  /// `channel` in the body is accepted for older apps but ignored. `type=dine_in` is refused with 422 (hall orders.
  /// are taken by staff on the POS). An `Idempotency-Key` header makes retries safe: the same key with the same body.
  /// within 24 hours returns the first response (header `Idempotent-Replayed: true`), with another body 409.
  ///
  /// P1-32 (docs/ZONES.md): when the store has delivery zones, a `delivery` order is routed and priced by the zone.
  /// that covers `latitude`/`longitude`, exactly as `GET /delivery/quote` prices it: the zone's fee (free past its.
  /// threshold) and minimum order replace the store-wide ones, any fee the client sends is ignored. Without.
  /// `branch_id` the branch is picked automatically (the zone's branch, else the nearest open one); with it, that.
  /// branch must serve a zone covering the point. 422 with `data.reason`: `outside_zone`, `branch_outside_zone`,.
  /// `branch_closed`, or `below_minimum_order` (with `data.min_order_amount` and `data.subtotal`). Stores without.
  /// zones keep the branch radius rule and the store's delivery fee.
  ///
  /// P6-31 (docs/MENU.md "Kombo"): a combo line sends its picks in `items.*.combo`; 422 with `code` / `data.reason`.
  /// `combo_option_unavailable` (a stale pick: refresh the menu), `combo_slot_required`, `combo_slot_limit` or.
  /// `combo_option_invalid`.
  ///
  /// P4-32: a payment provider the RIZQIM team switched off (Tizim → To'lov tizimlari) is a 422 with `code` and.
  /// `data.reason` `payment_provider_inactive` (and `errors.payment_method`); the store's payment settings already.
  /// show it `{enabled: false, available: false}`. In test mode a Payme `payment_url` opens Payme's sandbox checkout.
  /// The same 422 shape with `payment_provider_unconfigured` when the order would be paid to the platform's merchant.
  /// account and its ids are not set (no order is created).
  ///
  /// Audit au4: `apartment` and `floor` (delivery) are kept on the order (`shipping_address.apartment` / `.floor`) and.
  /// added to the address line staff read ("Chilonzor 12, 45-xonadon, 3-qavat"). `expected_total` is the total the.
  /// customer confirmed (`total` of `POST /orders/preview`): when the server prices the order differently now, nothing.
  /// is placed and the answer is 422 with `code` / `data.reason` `total_changed` and the current `data.total`; the.
  /// amount charged is always the server's. `payment_expires_at`: until when an online order waits for its payment.
  /// before it is cancelled as unpaid (null for cash / keshbek); `POST /orders/{uuid}/payment-link` gives the link again.
  ///
  /// Phase 9 (C0-S2), an order from the customer app (channel `mobile`): `Idempotency-Key` is required and is a UUID.
  /// (400 `idempotency_key_required`), `expected_total` is required (422); dishes and prices are the Mini App's.
  /// (`telegram`); `payment_method=keshbek` is refused for the first 24 hours after a sign-in on a new device (400.
  /// `new_device_hold`); after paying, the customer returns to the app. The app stores' review account places nothing.
  /// (409 `review_account`). What became of an order whose answer was lost: `GET /checkout/attempts/{key}`; a key it.
  /// answered 404 about places nothing any more (409 `attempt_abandoned`): the order is sent with a new one.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/orders')
  Future<PostV1OrdersResponse> orderStore({
    @Body() required V1OrdersRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Preview an order's total (checkout).
  ///
  /// Audit au4: what `POST /orders` would charge for this cart, priced by the same code, without placing anything:.
  /// the items subtotal at the menu's current prices, the promo code's discount (with its cap and minimum), the.
  /// delivery fee (the zone's or the store's), the branch's packaging lines (module packaging, never discounted) and.
  /// the total. The cart shows this total and sends it back as `expected_total`. No payment method is needed. An order.
  /// below the minimum is still priced (`meets_min_order` false, `min_order_amount` the zone's or the store's); every.
  /// other refusal is the one `POST /orders` would give: 422 with `errors` (a dish sold out or stopped, a broken.
  /// modifier rule, `errors.promo_code` for a code that no longer applies), 422 with `data.reason` for a delivery.
  /// zone refusal, 400 with the reason otherwise (store closed, branch not found...). Money is decimal strings.
  /// `keshbek_held_until` (ISO 8601) only in the customer app and only while it is so: keshbek does not pay from this.
  /// new device until then (`POST /orders` answers 400 `new_device_hold`).
  @POST('/v1/orders/preview')
  Future<PostV1OrdersPreviewResponse> orderPreview({
    @Body() required V1OrdersPreviewRequestBody body,
  });

  /// Assign a courier to an order (orders.assign_courier).
  ///
  /// 403/422 when the order's status does not allow it or the courier is not the store's. P2-30: by permission.
  /// (orders.assign_courier with orders.manage on this order: OrderPolicy::assignCourier), not by role. `user` and.
  /// `courier` in the answer are {id, name, phone} (wave X round 2). Phase 8: `expect_status` (optional): the status.
  /// the person saw, as on POST /staff/orders/{uuid}/status. The order has another one by now: 409 with `data.reason`.
  /// `stale` and the `status` it has, nothing changed. The courier it already has asked for again is the unchanged.
  /// 200. Left out: nothing is compared.
  @POST('/v1/orders/{uuid}/assign-courier')
  Future<PostV1OrdersUuidAssignCourierResponse> orderAssignCourier({
    @Path('uuid') required String uuid,
    @Body() required V1OrdersUuidAssignCourierRequestBody body,
  });

  /// Cancel own order (customer).
  ///
  /// The customer cancels their own order: while it is new and unpaid, or paid after the store's.
  /// closing and not decided yet (Order::isCancellableByCustomer, `can_cancel`), always with the reason customer_request.
  /// Money that was paid goes back as of any cancelled paid order. Stock, promo use and the like come back as with any cancellation; a payment.
  /// arriving afterwards is refused by the payment webhooks. Returns the order as GET /orders lists it for its.
  /// customer (wave X round 2: the allowlist `CustomerOrderResource`, with `seller`, `receipts` and `refund`).
  @POST('/v1/orders/{uuid}/cancel')
  Future<PostV1OrdersUuidCancelResponse> orderCancel({
    @Path('uuid') required String uuid,
    @Body() V1OrdersUuidCancelRequestBody? body,
  });

  /// Mark an order delivered (courier).
  ///
  /// 403/422 when the order's status or the user's role does not allow it. A courier's answer is the courier.
  /// shape of GET /orders, already finished: no phone, address, coordinates or comment (wave X, X8).
  ///
  /// Phase 7 (K1), a store with `courier_app` that hands over by code: the order's courier sends the customer's 4 digits.
  /// in `code`. 422 `data.reason`: `confirmation_required` (no code sent), `code_invalid` (`data.attempts_left`),.
  /// `code_locked` (five wrong ones: the store's staff confirm it). Every other store ignores the field.
  @POST('/v1/orders/{uuid}/complete')
  Future<PostV1OrdersUuidCompleteResponse> orderComplete({
    @Path('uuid') required String uuid,
    @Body() V1OrdersUuidCompleteRequestBody? body,
  });

  /// Get the payment link of an own unpaid order again (customer).
  ///
  /// Audit au4: the Click / Payme / Paylov checkout link of the caller's own online order that is still unpaid, for a.
  /// customer who closed the payment page (`payment_url` is otherwise only in the answer of `POST /orders`). Nothing.
  /// is written: asking again gives the same link. `expires_at`: when the order is cancelled if it stays unpaid (null.
  /// once the store took it on). 404 for an order that is not the caller's. 422 with `code` / `data.reason`:.
  /// `not_online_payment` (cash, keshbek), `already_paid`, `order_closed` (cancelled, rejected, refunded),.
  /// `payment_expired` (the time to pay is over: the order is being cancelled), `payment_in_progress` (a Paylov.
  /// payment is still being confirmed) or `payment_unavailable` (the provider is switched off or not set up).
  @POST('/v1/orders/{uuid}/payment-link')
  Future<PostV1OrdersUuidPaymentLinkResponse> orderPaymentLink({
    @Path('uuid') required String uuid,
  });

  /// Change an order's status (owner, manager, courier).
  ///
  /// Only the transitions the order's state machine allows; cancelling or rejecting needs a `reason`. Answers 200.
  /// with the unchanged order when it is already in that status; 403/422 when the transition is not allowed.
  /// Delivery stage 1, in a store with `self_delivery`: `on_the_way` without `courier_id` for a delivery order that has no.
  /// courier: whoever asks carries it; without the flag the server picks a courier.
  /// A courier's answer is the courier shape of GET /orders (wave X, X8). For staff `user` and `courier` are.
  /// {id, name, phone} (round 2).
  @POST('/v1/orders/{uuid}/status')
  Future<PostV1OrdersUuidStatusResponse> orderUpdateStatus({
    @Path('uuid') required String uuid,
    @Body() required V1OrdersUuidStatusRequestBody body,
  });

  /// Kuryer qayerda: follow the courier of an own order (customer).
  ///
  /// `position` only while the courier is on the way to this customer next (`delivering`, `arrived`) and the.
  /// point is not older than `visible_s`; else null, and `state` says why. `visible_s`: two minutes, and more while the server.
  /// slows the phones down; the page hides the point by itself when its age is above it. Near the door of another customer of.
  /// the same trip it is null too, and the state stays: say the words without a map. `delivering_other`: another customer.
  /// comes first, `eta_minutes` counts that stop. No surname and no phone number.
  /// `pickup`: the branch the order left from, beside `position` only; null as well when the branch has no place.
  /// `eta_minutes`: a rough one, in steps of five; null when unknown.
  ///
  /// Ask again after `next_poll_s`; stop at `finished` and `unavailable`. The ETag is weak and covers everything but.
  /// `age_s`: after a 304 the page goes on counting the age itself, and asks at the pace of the last 200.
  ///
  /// 404 `not_found` for an order that is not the caller's.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer.
  @GET('/v1/orders/{uuid}/tracking')
  Future<GetV1OrdersUuidTrackingResponse> orderTrackingShow({
    @Path('uuid') required String uuid,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Pickup times of a branch.
  ///
  /// `enabled: false` (and no slots) when the branch does not take orders for later. Otherwise every `slot_minutes`.
  /// from the earliest allowed time (`min_lead_minutes` from now) to the end of the window, inside the hours of.
  /// the branch, else the store's (24/7: all day): `at` (UTC, send it back as `pickup_at`), `time` ("HH:MM", the store's), `business_date`. 404 for a.
  /// branch that is not the store's or not active, or a store that does not sell (not active: finance hold, payment.
  /// required, suspended...). The answer is kept for the current minute per branch (a settings change shows from the.
  /// next minute); 30 requests a minute per address.
  @GET('/v1/stores/{store}/branches/{branch}/pickup-slots')
  Future<GetV1StoresStoreBranchesBranchPickupSlotsResponse> pickupSlotsIndex({
    @Path('store') required String store,
    @Path('branch') required String branch,
  });
}
