// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unreceipted4.dart';
import 'manual_receipts4.dart';
import 'refunded_without_receipt4.dart';
import 'period17.dart';
import 'sales12.dart';
import 'by_tender6.dart';
import 'cards4.dart';
import 'qr_providers4.dart';
import 'by_channel6.dart';
import 'online_orders4.dart';
import 'self_delivery_cash4.dart';
import 'by_waiter5.dart';
import 'discounts5.dart';
import 'continued4.dart';
import 'tender_changes4.dart';
import 'late_payments5.dart';
import 'voids5.dart';
import 'batch_writeoffs5.dart';
import 'refunds15.dart';
import 'deposits5.dart';
import 'credit7.dart';
import 'tips16.dart';
import 'vouchers5.dart';
import 'banquets4.dart';
import 'cash7.dart';
import 'movements5.dart';
import 'pending_receipts2.dart';

part 'summary18.g.dart';

@JsonSerializable()
class Summary18 {
  const Summary18({
    required this.shiftUuid,
    required this.generatedAt,
    required this.period,
    required this.sales,
    required this.byTender,
    required this.cards,
    required this.qrProviders,
    required this.byChannel,
    required this.byWaiter,
    required this.discounts,
    required this.voids,
    required this.batchWriteoffs,
    required this.refunds,
    required this.deposits,
    required this.credit,
    required this.tips,
    required this.vouchers,
    required this.banquets,
    required this.cash,
    required this.movements,
    this.unreceipted,
    this.manualReceipts,
    this.refundedWithoutReceipt,
    this.onlineOrders,
    this.selfDeliveryCash,
    this.continued,
    this.tenderChanges,
    this.latePayments,
    this.openOrders,
    this.pendingReceipts,
  });

  factory Summary18.fromJson(Map<String, Object?> json) =>
      _$Summary18FromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  @JsonKey(name: 'generated_at')
  final String generatedAt;
  final Unreceipted4? unreceipted;
  @JsonKey(name: 'manual_receipts')
  final ManualReceipts4? manualReceipts;
  @JsonKey(name: 'refunded_without_receipt')
  final RefundedWithoutReceipt4? refundedWithoutReceipt;
  final Period17 period;
  final Sales12 sales;
  @JsonKey(name: 'by_tender')
  final List<ByTender6> byTender;
  final List<Cards4> cards;
  @JsonKey(name: 'qr_providers')
  final List<QrProviders4> qrProviders;
  @JsonKey(name: 'by_channel')
  final List<ByChannel6> byChannel;
  @JsonKey(name: 'online_orders')
  final OnlineOrders4? onlineOrders;
  @JsonKey(name: 'self_delivery_cash')
  final List<SelfDeliveryCash4>? selfDeliveryCash;
  @JsonKey(name: 'by_waiter')
  final List<ByWaiter5> byWaiter;
  final Discounts5 discounts;
  final Continued4? continued;
  @JsonKey(name: 'tender_changes')
  final TenderChanges4? tenderChanges;
  @JsonKey(name: 'late_payments')
  final LatePayments5? latePayments;
  final Voids5 voids;
  @JsonKey(name: 'batch_writeoffs')
  final BatchWriteoffs5 batchWriteoffs;
  final Refunds15 refunds;
  final Deposits5 deposits;
  final Credit7 credit;
  final Tips16 tips;
  final Vouchers5 vouchers;
  final Banquets4 banquets;
  final Cash7 cash;
  final List<Movements5> movements;
  @JsonKey(name: 'open_orders')
  final List<String>? openOrders;
  @JsonKey(name: 'pending_receipts')
  final PendingReceipts2? pendingReceipts;

  Map<String, Object?> toJson() => _$Summary18ToJson(this);
}
