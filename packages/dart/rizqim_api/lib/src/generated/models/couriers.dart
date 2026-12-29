// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier5.dart';

part 'couriers.g.dart';

@JsonSerializable()
class Couriers {
  const Couriers({
    required this.courier,
    required this.deliveries,
    required this.total,
    required this.inCashAccount,
    required this.paid,
    required this.unpaid,
    required this.unpaidAll,
  });

  factory Couriers.fromJson(Map<String, Object?> json) =>
      _$CouriersFromJson(json);

  final Courier5 courier;
  final int deliveries;
  final String total;
  @JsonKey(name: 'in_cash_account')
  final String inCashAccount;
  final String paid;
  final String unpaid;
  @JsonKey(name: 'unpaid_all')
  final String unpaidAll;

  Map<String, Object?> toJson() => _$CouriersToJson(this);
}
