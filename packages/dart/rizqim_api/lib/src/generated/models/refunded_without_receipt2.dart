// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunded_without_receipt2.g.dart';

@JsonSerializable()
class RefundedWithoutReceipt2 {
  const RefundedWithoutReceipt2({required this.count, required this.amount});

  factory RefundedWithoutReceipt2.fromJson(Map<String, Object?> json) =>
      _$RefundedWithoutReceipt2FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$RefundedWithoutReceipt2ToJson(this);
}
