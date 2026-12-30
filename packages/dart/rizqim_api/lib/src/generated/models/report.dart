// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unreceipted.dart';
import 'manual_receipts.dart';
import 'refunded_without_receipt.dart';
import 'period14.dart';
import 'sales3.dart';
import 'by_tender3.dart';
import 'cards.dart';
import 'qr_providers.dart';
import 'by_channel3.dart';
import 'online_orders.dart';
import 'self_delivery_cash.dart';
import 'by_waiter2.dart';
import 'discounts2.dart';
import 'continued.dart';
import 'tender_changes.dart';
import 'late_payments2.dart';
import 'voids2.dart';
import 'batch_writeoffs2.dart';
import 'refunds9.dart';
import 'deposits2.dart';
import 'credit4.dart';
import 'tips13.dart';
import 'vouchers2.dart';
import 'banquets.dart';
import 'cash4.dart';
import 'movements2.dart';

part 'report.g.dart';

@JsonSerializable()
class Report {
  const Report({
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

  factory Report.fromJson(Map<String, Object?> json) => _$ReportFromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  @JsonKey(name: 'generated_at')
  final String generatedAt;
  final Unreceipted? unreceipted;
  @JsonKey(name: 'manual_receipts')
  final ManualReceipts? manualReceipts;
  @JsonKey(name: 'refunded_without_receipt')
  final RefundedWithoutReceipt? refundedWithoutReceipt;
  final Period14 period;
  final Sales3 sales;
  @JsonKey(name: 'by_tender')
  final List<ByTender3> byTender;
  final List<Cards> cards;
  @JsonKey(name: 'qr_providers')
  final List<QrProviders> qrProviders;
  @JsonKey(name: 'by_channel')
  final List<ByChannel3> byChannel;
  @JsonKey(name: 'online_orders')
  final OnlineOrders? onlineOrders;
  @JsonKey(name: 'self_delivery_cash')
  final List<SelfDeliveryCash>? selfDeliveryCash;
  @JsonKey(name: 'by_waiter')
  final List<ByWaiter2> byWaiter;
  final Discounts2 discounts;
  final Continued? continued;
  @JsonKey(name: 'tender_changes')
  final TenderChanges? tenderChanges;
  @JsonKey(name: 'late_payments')
  final LatePayments2? latePayments;
  final Voids2 voids;
  @JsonKey(name: 'batch_writeoffs')
  final BatchWriteoffs2 batchWriteoffs;
  final Refunds9 refunds;
  final Deposits2 deposits;
  final Credit4 credit;
  final Tips13 tips;
  final Vouchers2 vouchers;
  final Banquets banquets;
  final Cash4 cash;
  final List<Movements2> movements;

  Map<String, Object?> toJson() => _$ReportToJson(this);
}
