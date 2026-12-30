// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unreceipted5.dart';
import 'manual_receipts5.dart';
import 'refunded_without_receipt5.dart';
import 'period18.dart';
import 'sales15.dart';
import 'by_tender7.dart';
import 'cards5.dart';
import 'qr_providers5.dart';
import 'by_channel7.dart';
import 'online_orders5.dart';
import 'self_delivery_cash5.dart';
import 'by_waiter6.dart';
import 'discounts6.dart';
import 'continued5.dart';
import 'tender_changes5.dart';
import 'late_payments6.dart';
import 'voids6.dart';
import 'batch_writeoffs6.dart';
import 'refunds17.dart';
import 'deposits6.dart';
import 'credit8.dart';
import 'tips17.dart';
import 'vouchers6.dart';
import 'banquets5.dart';
import 'cash8.dart';
import 'movements6.dart';

part 'report3.g.dart';

@JsonSerializable()
class Report3 {
  const Report3({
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
  });

  factory Report3.fromJson(Map<String, Object?> json) =>
      _$Report3FromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  @JsonKey(name: 'generated_at')
  final String generatedAt;
  final Unreceipted5? unreceipted;
  @JsonKey(name: 'manual_receipts')
  final ManualReceipts5? manualReceipts;
  @JsonKey(name: 'refunded_without_receipt')
  final RefundedWithoutReceipt5? refundedWithoutReceipt;
  final Period18 period;
  final Sales15 sales;
  @JsonKey(name: 'by_tender')
  final List<ByTender7> byTender;
  final List<Cards5> cards;
  @JsonKey(name: 'qr_providers')
  final List<QrProviders5> qrProviders;
  @JsonKey(name: 'by_channel')
  final List<ByChannel7> byChannel;
  @JsonKey(name: 'online_orders')
  final OnlineOrders5? onlineOrders;
  @JsonKey(name: 'self_delivery_cash')
  final List<SelfDeliveryCash5>? selfDeliveryCash;
  @JsonKey(name: 'by_waiter')
  final List<ByWaiter6> byWaiter;
  final Discounts6 discounts;
  final Continued5? continued;
  @JsonKey(name: 'tender_changes')
  final TenderChanges5? tenderChanges;
  @JsonKey(name: 'late_payments')
  final LatePayments6? latePayments;
  final Voids6 voids;
  @JsonKey(name: 'batch_writeoffs')
  final BatchWriteoffs6 batchWriteoffs;
  final Refunds17 refunds;
  final Deposits6 deposits;
  final Credit8 credit;
  final Tips17 tips;
  final Vouchers6 vouchers;
  final Banquets5 banquets;
  final Cash8 cash;
  final List<Movements6> movements;

  Map<String, Object?> toJson() => _$Report3ToJson(this);
}
