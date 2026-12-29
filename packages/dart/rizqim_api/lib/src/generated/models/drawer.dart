// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'drawer.g.dart';

@JsonSerializable()
class Drawer {
  const Drawer({
    required this.opening,
    required this.sales,
    required this.repayments,
    required this.deposits,
    required this.vouchers,
    required this.banquets,
    required this.tips,
    required this.couriersIn,
    required this.cashIn,
    required this.refunds,
    required this.depositRefunds,
    required this.banquetRefunds,
    required this.tipPayouts,
    required this.expenses,
    required this.couriersOut,
    required this.owner,
    required this.collection,
    required this.countOver,
    required this.betweenIn,
    required this.countShort,
    required this.betweenOut,
    required this.expected,
  });

  factory Drawer.fromJson(Map<String, Object?> json) => _$DrawerFromJson(json);

  final String opening;
  final String sales;
  final String repayments;
  final String deposits;
  final String vouchers;
  final String banquets;
  final String tips;
  @JsonKey(name: 'couriers_in')
  final String couriersIn;
  @JsonKey(name: 'cash_in')
  final String cashIn;
  final String refunds;
  @JsonKey(name: 'deposit_refunds')
  final String depositRefunds;
  @JsonKey(name: 'banquet_refunds')
  final String banquetRefunds;
  @JsonKey(name: 'tip_payouts')
  final String tipPayouts;
  final String expenses;
  @JsonKey(name: 'couriers_out')
  final String couriersOut;
  final String owner;
  final String collection;
  @JsonKey(name: 'count_over')
  final String countOver;
  @JsonKey(name: 'between_in')
  final String betweenIn;
  @JsonKey(name: 'count_short')
  final String countShort;
  @JsonKey(name: 'between_out')
  final String betweenOut;
  final String expected;

  Map<String, Object?> toJson() => _$DrawerToJson(this);
}
