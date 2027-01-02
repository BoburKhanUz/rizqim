// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store7.dart';
import 'sales.dart';
import 'by_tender2.dart';
import 'by_waiter.dart';
import 'discounts.dart';
import 'voids.dart';
import 'refunds2.dart';
import 'cash2.dart';
import 'repayments.dart';
import 'deposits.dart';
import 'batch_writeoffs.dart';
import 'shifts4.dart';
import 'branches8.dart';
import 'online.dart';
import 'late_payments.dart';
import 'unassigned_payments.dart';
import 'top_products2.dart';
import 'compare.dart';

part 'data303.g.dart';

@JsonSerializable()
class Data303 {
  const Data303({
    required this.businessDate,
    required this.timezone,
    required this.generatedAt,
    required this.basis,
    required this.finalValue,
    required this.store,
    required this.sales,
    required this.byTender,
    required this.byWaiter,
    required this.discounts,
    required this.voids,
    required this.refunds,
    required this.cash,
    required this.repayments,
    required this.deposits,
    required this.batchWriteoffs,
    required this.shifts,
    required this.branches,
    required this.online,
    required this.latePayments,
    required this.grandTotal,
    required this.unassignedPayments,
    required this.topProducts,
    required this.compare,
  });

  factory Data303.fromJson(Map<String, Object?> json) =>
      _$Data303FromJson(json);

  @JsonKey(name: 'business_date')
  final String businessDate;
  final String timezone;
  @JsonKey(name: 'generated_at')
  final String generatedAt;
  final String basis;

  /// The name has been replaced because it contains a keyword. Original name: `final`.
  @JsonKey(name: 'final')
  final bool finalValue;
  final Store7 store;
  final Sales sales;
  @JsonKey(name: 'by_tender')
  final List<ByTender2> byTender;
  @JsonKey(name: 'by_waiter')
  final List<ByWaiter> byWaiter;
  final Discounts discounts;
  final Voids voids;
  final Refunds2 refunds;
  final Cash2 cash;
  final Repayments repayments;
  final Deposits deposits;
  @JsonKey(name: 'batch_writeoffs')
  final BatchWriteoffs batchWriteoffs;
  final List<Shifts4> shifts;
  final List<Branches8> branches;
  final Online online;
  @JsonKey(name: 'late_payments')
  final LatePayments latePayments;
  @JsonKey(name: 'grand_total')
  final String grandTotal;
  @JsonKey(name: 'unassigned_payments')
  final UnassignedPayments unassignedPayments;
  @JsonKey(name: 'top_products')
  final List<TopProducts2> topProducts;
  final Compare compare;

  Map<String, Object?> toJson() => _$Data303ToJson(this);
}
