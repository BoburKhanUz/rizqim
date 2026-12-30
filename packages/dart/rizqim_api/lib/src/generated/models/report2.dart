// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unreceipted2.dart';
import 'manual_receipts2.dart';
import 'refunded_without_receipt2.dart';
import 'period15.dart';
import 'sales6.dart';
import 'by_tender4.dart';
import 'cards2.dart';
import 'qr_providers2.dart';
import 'by_channel4.dart';
import 'online_orders2.dart';
import 'self_delivery_cash2.dart';
import 'by_waiter3.dart';
import 'discounts3.dart';
import 'continued2.dart';
import 'tender_changes2.dart';
import 'late_payments3.dart';
import 'voids3.dart';
import 'batch_writeoffs3.dart';
import 'refunds11.dart';
import 'deposits3.dart';
import 'credit5.dart';
import 'tips14.dart';
import 'vouchers3.dart';
import 'banquets2.dart';
import 'cash5.dart';
import 'movements3.dart';

part 'report2.g.dart';

@JsonSerializable()
class Report2 {
  const Report2({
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

  factory Report2.fromJson(Map<String, Object?> json) =>
      _$Report2FromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  @JsonKey(name: 'generated_at')
  final String generatedAt;
  final Unreceipted2? unreceipted;
  @JsonKey(name: 'manual_receipts')
  final ManualReceipts2? manualReceipts;
  @JsonKey(name: 'refunded_without_receipt')
  final RefundedWithoutReceipt2? refundedWithoutReceipt;
  final Period15 period;
  final Sales6 sales;
  @JsonKey(name: 'by_tender')
  final List<ByTender4> byTender;
  final List<Cards2> cards;
  @JsonKey(name: 'qr_providers')
  final List<QrProviders2> qrProviders;
  @JsonKey(name: 'by_channel')
  final List<ByChannel4> byChannel;
  @JsonKey(name: 'online_orders')
  final OnlineOrders2? onlineOrders;
  @JsonKey(name: 'self_delivery_cash')
  final List<SelfDeliveryCash2>? selfDeliveryCash;
  @JsonKey(name: 'by_waiter')
  final List<ByWaiter3> byWaiter;
  final Discounts3 discounts;
  final Continued2? continued;
  @JsonKey(name: 'tender_changes')
  final TenderChanges2? tenderChanges;
  @JsonKey(name: 'late_payments')
  final LatePayments3? latePayments;
  final Voids3 voids;
  @JsonKey(name: 'batch_writeoffs')
  final BatchWriteoffs3 batchWriteoffs;
  final Refunds11 refunds;
  final Deposits3 deposits;
  final Credit5 credit;
  final Tips14 tips;
  final Vouchers3 vouchers;
  final Banquets2 banquets;
  final Cash5 cash;
  final List<Movements3> movements;

  Map<String, Object?> toJson() => _$Report2ToJson(this);
}
