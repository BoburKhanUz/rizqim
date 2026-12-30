// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'cancel_reason.dart';
import 'fleet8.dart';
import 'items101.dart';
import 'order_status.dart';
import 'order_type.dart';
import 'packaging_lines42.dart';
import 'payment_status.dart';
import 'receipts3.dart';
import 'refund2.dart';
import 'seller.dart';
import 'shipping_address.dart';

part 'customer_order_resource.g.dart';

@JsonSerializable()
class CustomerOrderResource {
  const CustomerOrderResource({
    required this.subtotal,
    required this.uuid,
    required this.shortCode,
    required this.storeId,
    required this.branchId,
    required this.storeName,
    required this.branchName,
    required this.storePhone,
    required this.status,
    required this.paymentStatus,
    required this.paymentMethod,
    required this.orderType,
    required this.type,
    required this.currency,
    required this.id,
    required this.discount,
    required this.deliveryPrice,
    required this.packagingAmount,
    required this.packagingLines,
    required this.totalPrice,
    required this.notes,
    required this.cancelReason,
    required this.cancelNote,
    required this.address,
    required this.shippingAddress,
    required this.queueNumber,
    required this.deliveryCode,
    required this.pickupAt,
    required this.paymentExpiresAt,
    required this.canCancel,
    required this.createdAt,
    required this.updatedAt,
    required this.items,
    required this.seller,
    required this.receipts,
    required this.refund,
    required this.refundAmount,
    required this.refundDue,
    required this.refundReturned,
    required this.pickupStatus,
    this.fleet,
  });

  factory CustomerOrderResource.fromJson(Map<String, Object?> json) =>
      _$CustomerOrderResourceFromJson(json);

  final int id;
  final String uuid;
  @JsonKey(name: 'short_code')
  final String? shortCode;

  /// The rating form and the complaint form name the store and the order by these
  @JsonKey(name: 'store_id')
  final int storeId;
  @JsonKey(name: 'branch_id')
  final int? branchId;

  /// Whose order it is and whom to call: the branch's phone, else the store's
  @JsonKey(name: 'store_name')
  final String storeName;
  @JsonKey(name: 'branch_name')
  final String? branchName;
  @JsonKey(name: 'store_phone')
  final String? storePhone;
  final OrderStatus status;
  @JsonKey(name: 'payment_status')
  final PaymentStatus paymentStatus;
  @JsonKey(name: 'payment_method')
  final String paymentMethod;
  @JsonKey(name: 'order_type')
  final OrderType orderType;
  final String type;
  final String currency;

  /// What the customer was charged, line by line
  final String subtotal;
  final String discount;
  @JsonKey(name: 'delivery_price')
  final String deliveryPrice;
  @JsonKey(name: 'packaging_amount')
  final String packagingAmount;
  @JsonKey(name: 'packaging_lines')
  final List<PackagingLines42> packagingLines;
  @JsonKey(name: 'total_price')
  final String totalPrice;

  /// The customer's own comment and delivery point
  final String? notes;
  @JsonKey(name: 'cancel_reason')
  final CancelReason? cancelReason;
  @JsonKey(name: 'cancel_note')
  final String? cancelNote;
  final String? address;
  @JsonKey(name: 'shipping_address')
  final ShippingAddress? shippingAddress;

  /// P6-13 / P6-34: the pickup number the counter calls and a pickup for later
  @JsonKey(name: 'queue_number')
  final int? queueNumber;
  @JsonKey(name: 'pickup_status')
  final String? pickupStatus;
  @JsonKey(name: 'pickup_at')
  final String? pickupAt;

  /// Until when an online order waits for its payment; null when it does not
  @JsonKey(name: 'payment_expires_at')
  final String? paymentExpiresAt;

  /// Whether POST /orders/{uuid}/cancel is open to them now
  @JsonKey(name: 'can_cancel')
  final bool canCancel;
  @JsonKey(name: 'created_at')
  final String? createdAt;
  @JsonKey(name: 'updated_at')
  final String? updatedAt;
  final List<Items101> items;

  /// The seller when the order was placed (App\Domain\Receipts\SellerDetails)
  final Seller? seller;

  /// The order's fiscal receipts; `url` is only ever an https ofd.soliq.uz link
  final List<Receipts3> receipts;

  /// A refund the restaurant makes from its own account (owner decision 4), else null
  final Refund2? refund;

  /// What was approved to go back of a paid order in parts, in all; null when there is none (the refund of the.
  /// whole delivered order is its status, `refunded`).
  @JsonKey(name: 'refund_amount')
  final String? refundAmount;

  /// What is still on its way back to the customer of a cancelled, rejected, refunded or partly refunded order;.
  /// null when no refund was decided.
  @JsonKey(name: 'refund_due')
  final String? refundDue;

  /// What the customer has again: seen back at the provider, on the keshbek balance, or written down as given back.
  /// by the restaurant or RIZQIM; null when no refund was decided.
  @JsonKey(name: 'refund_returned')
  final String? refundReturned;

  /// Phase 7 (K1): the 4 digits the customer tells the courier at the door; null unless the order is on its way.
  /// and the store hands over by code.
  @JsonKey(name: 'delivery_code')
  final String? deliveryCode;

  /// Until the food leaves the store, who is to bring an order of RIZQIM's couriers; no such key in any other order
  final Fleet8? fleet;

  Map<String, Object?> toJson() => _$CustomerOrderResourceToJson(this);
}
