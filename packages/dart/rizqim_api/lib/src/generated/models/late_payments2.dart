// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'late_payments2.g.dart';

@JsonSerializable()
class LatePayments2 {
  const LatePayments2({
    required this.count,
    required this.amount,
    required this.cash,
    this.tips,
  });

  factory LatePayments2.fromJson(Map<String, Object?> json) =>
      _$LatePayments2FromJson(json);

  final int count;
  final String amount;
  final String cash;
  final String? tips;

  Map<String, Object?> toJson() => _$LatePayments2ToJson(this);
}
