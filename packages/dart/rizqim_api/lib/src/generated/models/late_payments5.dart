// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'late_payments5.g.dart';

@JsonSerializable()
class LatePayments5 {
  const LatePayments5({
    required this.count,
    required this.amount,
    required this.cash,
    this.tips,
  });

  factory LatePayments5.fromJson(Map<String, Object?> json) =>
      _$LatePayments5FromJson(json);

  final int count;
  final String amount;
  final String cash;
  final String? tips;

  Map<String, Object?> toJson() => _$LatePayments5ToJson(this);
}
