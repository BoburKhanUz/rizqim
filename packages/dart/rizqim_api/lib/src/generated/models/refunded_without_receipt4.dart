// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunded_without_receipt4.g.dart';

@JsonSerializable()
class RefundedWithoutReceipt4 {
  const RefundedWithoutReceipt4({required this.count, required this.amount});

  factory RefundedWithoutReceipt4.fromJson(Map<String, Object?> json) =>
      _$RefundedWithoutReceipt4FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$RefundedWithoutReceipt4ToJson(this);
}
