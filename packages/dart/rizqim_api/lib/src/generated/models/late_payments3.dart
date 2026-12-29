// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'late_payments3.g.dart';

@JsonSerializable()
class LatePayments3 {
  const LatePayments3({
    required this.count,
    required this.amount,
    required this.cash,
    this.tips,
  });

  factory LatePayments3.fromJson(Map<String, Object?> json) =>
      _$LatePayments3FromJson(json);

  final int count;
  final String amount;
  final String cash;
  final String? tips;

  Map<String, Object?> toJson() => _$LatePayments3ToJson(this);
}
