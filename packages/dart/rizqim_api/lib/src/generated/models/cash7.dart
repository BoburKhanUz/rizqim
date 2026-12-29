// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'opening_check12.dart';

part 'cash7.g.dart';

@JsonSerializable()
class Cash7 {
  const Cash7({
    required this.opening,
    required this.sales,
    required this.refunds,
    required this.cashIn,
    required this.cashOut,
    required this.wages,
    required this.purchases,
    required this.deposits,
    required this.depositRefunds,
    required this.repayments,
    required this.tips,
    required this.tipPayouts,
    required this.vouchers,
    required this.banquets,
    required this.banquetRefunds,
    required this.expected,
    this.openingCheck,
  });

  factory Cash7.fromJson(Map<String, Object?> json) => _$Cash7FromJson(json);

  final String opening;
  final String sales;
  final String refunds;
  @JsonKey(name: 'cash_in')
  final String cashIn;
  @JsonKey(name: 'cash_out')
  final String cashOut;
  final String wages;
  final String purchases;
  final String deposits;
  @JsonKey(name: 'deposit_refunds')
  final String depositRefunds;
  final String repayments;
  final String tips;
  @JsonKey(name: 'tip_payouts')
  final String tipPayouts;
  final String vouchers;
  final String banquets;
  @JsonKey(name: 'banquet_refunds')
  final String banquetRefunds;
  final String expected;
  @JsonKey(name: 'opening_check')
  final OpeningCheck12? openingCheck;

  Map<String, Object?> toJson() => _$Cash7ToJson(this);
}
