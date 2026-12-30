// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unreceipted3.dart';
import 'manual_receipts3.dart';
import 'refunded_without_receipt3.dart';
import 'period16.dart';
import 'sales9.dart';
import 'by_tender5.dart';
import 'cards3.dart';
import 'qr_providers3.dart';
import 'by_channel5.dart';
import 'online_orders3.dart';
import 'self_delivery_cash3.dart';
import 'by_waiter4.dart';
import 'discounts4.dart';
import 'continued3.dart';
import 'tender_changes3.dart';
import 'late_payments4.dart';
import 'voids4.dart';
import 'batch_writeoffs4.dart';
import 'refunds13.dart';
import 'deposits4.dart';
import 'credit6.dart';
import 'tips15.dart';
import 'vouchers4.dart';
import 'banquets3.dart';
import 'cash6.dart';
import 'movements4.dart';
import 'pending_receipts.dart';

part 'summary17.g.dart';

@JsonSerializable()
class Summary17 {
  const Summary17({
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

  factory Summary17.fromJson(Map<String, Object?> json) =>
      _$Summary17FromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  @JsonKey(name: 'generated_at')
  final String generatedAt;
  final Unreceipted3? unreceipted;
  @JsonKey(name: 'manual_receipts')
  final ManualReceipts3? manualReceipts;
  @JsonKey(name: 'refunded_without_receipt')
  final RefundedWithoutReceipt3? refundedWithoutReceipt;
  final Period16 period;
  final Sales9 sales;
  @JsonKey(name: 'by_tender')
  final List<ByTender5> byTender;
  final List<Cards3> cards;
  @JsonKey(name: 'qr_providers')
  final List<QrProviders3> qrProviders;
  @JsonKey(name: 'by_channel')
  final List<ByChannel5> byChannel;
  @JsonKey(name: 'online_orders')
  final OnlineOrders3? onlineOrders;
  @JsonKey(name: 'self_delivery_cash')
  final List<SelfDeliveryCash3>? selfDeliveryCash;
  @JsonKey(name: 'by_waiter')
  final List<ByWaiter4> byWaiter;
  final Discounts4 discounts;
  final Continued3? continued;
  @JsonKey(name: 'tender_changes')
  final TenderChanges3? tenderChanges;
  @JsonKey(name: 'late_payments')
  final LatePayments4? latePayments;
  final Voids4 voids;
  @JsonKey(name: 'batch_writeoffs')
  final BatchWriteoffs4 batchWriteoffs;
  final Refunds13 refunds;
  final Deposits4 deposits;
  final Credit6 credit;
  final Tips15 tips;
  final Vouchers4 vouchers;
  final Banquets3 banquets;
  final Cash6 cash;
  final List<Movements4> movements;
  @JsonKey(name: 'open_orders')
  final List<String>? openOrders;
  @JsonKey(name: 'pending_receipts')
  final PendingReceipts? pendingReceipts;

  Map<String, Object?> toJson() => _$Summary17ToJson(this);
}
