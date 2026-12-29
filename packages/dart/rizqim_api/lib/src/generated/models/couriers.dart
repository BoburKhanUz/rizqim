// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier5.dart';
import 'payments.dart';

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
    required this.withoutPay,
    required this.appOff,
    required this.payments,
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
  @JsonKey(name: 'without_pay')
  final int withoutPay;
  @JsonKey(name: 'app_off')
  final int appOff;
  final List<Payments> payments;

  Map<String, Object?> toJson() => _$CouriersToJson(this);
}
