// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'cancel_reason.dart';
import 'items83.dart';
import 'order_status.dart';
import 'order_type.dart';
import 'packaging_lines35.dart';
import 'payment_status.dart';
import 'receipts3.dart';
import 'refund2.dart';
import 'seller.dart';
import 'shipping_address.dart';

part 'customer_order_resource.g.dart';

@JsonSerializable()
class CustomerOrderResource {
  const CustomerOrderResource({
    required this.id,
    required this.uuid,
    required this.shortCode,
    required this.storeId,
    required this.branchId,
    required this.status,
    required this.paymentStatus,
    required this.paymentMethod,
    required this.orderType,
    required this.type,
    required this.currency,
    required this.subtotal,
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
    required this.pickupStatus,
    required this.pickupAt,
    required this.createdAt,
    required this.updatedAt,
    required this.items,
    required this.seller,
    required this.receipts,
    required this.refund,
    required this.deliveryCode,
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
  final List<PackagingLines35> packagingLines;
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
  @JsonKey(name: 'created_at')
  final String? createdAt;
  @JsonKey(name: 'updated_at')
  final String? updatedAt;
  final List<Items83> items;

  /// The seller when the order was placed (App\Domain\Receipts\SellerDetails)
  final Seller? seller;

  /// The order's fiscal receipts; `url` is only ever an https ofd.soliq.uz link
  final List<Receipts3> receipts;

  /// A refund the restaurant makes from its own account (owner decision 4), else null
  final Refund2? refund;

  /// Phase 7 (K1): the 4 digits the customer tells the courier at the door; null unless the order is on its way.
  /// and the store hands over by code.
  @JsonKey(name: 'delivery_code')
  final String? deliveryCode;

  Map<String, Object?> toJson() => _$CustomerOrderResourceToJson(this);
}
