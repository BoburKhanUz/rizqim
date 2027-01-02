// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'pickup53.dart';
import 'customer14.dart';
import 'delivery12.dart';
import 'courier18.dart';
import 'fleet7.dart';
import 'items106.dart';
import 'status_history3.dart';
import 'accepted_by3.dart';

part 'data564.g.dart';

@JsonSerializable()
class Data564 {
  const Data564({
    required this.serviceChargeAmount,
    required this.shortCode,
    required this.status,
    required this.statusLabel,
    required this.type,
    required this.channel,
    required this.storeId,
    required this.branchId,
    required this.branchName,
    required this.paymentMethod,
    required this.paymentStatus,
    required this.awaitsPayment,
    required this.pickup,
    required this.subtotal,
    required this.discount,
    required this.deliveryPrice,
    required this.uuid,
    required this.placeFeeAmount,
    required this.packagingAmount,
    required this.totalPrice,
    required this.notes,
    required this.guestsCount,
    required this.hallRef,
    required this.tableRef,
    required this.cancelReason,
    required this.cancelNote,
    required this.customer,
    required this.delivery,
    required this.tillRefundDue,
    required this.courier,
    required this.canMarkCashRefunded,
    required this.itemsTotal,
    required this.refundDue,
    required this.items,
    required this.createdAt,
    required this.updatedAt,
    required this.acceptedAt,
    required this.preparingAt,
    required this.readyAt,
    required this.closedAt,
    required this.waitingSeconds,
    required this.refundReturned,
    required this.statusHistory,
    required this.refundBy,
    required this.itemsReady,
    this.nextStatuses,
    this.fleet,
    this.canSendOut,
    this.acceptedBy,
    this.tillUnpaid,
  });

  factory Data564.fromJson(Map<String, Object?> json) =>
      _$Data564FromJson(json);

  final String uuid;
  @JsonKey(name: 'short_code')
  final String? shortCode;
  final String status;
  @JsonKey(name: 'status_label')
  final String statusLabel;
  final String type;
  final String channel;
  @JsonKey(name: 'store_id')
  final int storeId;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  @JsonKey(name: 'branch_name')
  final String? branchName;
  @JsonKey(name: 'payment_method')
  final String paymentMethod;
  @JsonKey(name: 'payment_status')
  final String paymentStatus;
  @JsonKey(name: 'awaits_payment')
  final bool awaitsPayment;
  final Pickup53? pickup;
  final String subtotal;
  final String discount;
  @JsonKey(name: 'delivery_price')
  final String deliveryPrice;
  @JsonKey(name: 'service_charge_amount')
  final String serviceChargeAmount;
  @JsonKey(name: 'place_fee_amount')
  final String placeFeeAmount;
  @JsonKey(name: 'packaging_amount')
  final String packagingAmount;
  @JsonKey(name: 'total_price')
  final String totalPrice;
  final String? notes;
  @JsonKey(name: 'guests_count')
  final int? guestsCount;
  @JsonKey(name: 'hall_ref')
  final String? hallRef;
  @JsonKey(name: 'table_ref')
  final String? tableRef;
  @JsonKey(name: 'cancel_reason')
  final String? cancelReason;
  @JsonKey(name: 'cancel_note')
  final String? cancelNote;
  final Customer14? customer;
  final Delivery12? delivery;
  @JsonKey(name: 'can_send_out')
  final bool? canSendOut;
  final Courier18? courier;
  final Fleet7? fleet;
  @JsonKey(name: 'items_total')
  final int itemsTotal;
  @JsonKey(name: 'items_ready')
  final int itemsReady;
  final List<Items106> items;
  @JsonKey(name: 'created_at')
  final String? createdAt;
  @JsonKey(name: 'updated_at')
  final String? updatedAt;
  @JsonKey(name: 'accepted_at')
  final String? acceptedAt;
  @JsonKey(name: 'preparing_at')
  final String? preparingAt;
  @JsonKey(name: 'ready_at')
  final String? readyAt;
  @JsonKey(name: 'closed_at')
  final String? closedAt;
  @JsonKey(name: 'waiting_seconds')
  final int waitingSeconds;
  @JsonKey(name: 'till_unpaid')
  final bool? tillUnpaid;
  @JsonKey(name: 'status_history')
  final List<StatusHistory3> statusHistory;
  @JsonKey(name: 'refund_by')
  final String? refundBy;
  @JsonKey(name: 'refund_returned')
  final bool? refundReturned;
  @JsonKey(name: 'refund_due')
  final String? refundDue;
  @JsonKey(name: 'can_mark_cash_refunded')
  final bool canMarkCashRefunded;
  @JsonKey(name: 'till_refund_due')
  final String? tillRefundDue;
  @JsonKey(name: 'accepted_by')
  final AcceptedBy3? acceptedBy;
  @JsonKey(name: 'next_statuses')
  final List<String>? nextStatuses;

  Map<String, Object?> toJson() => _$Data564ToJson(this);
}
