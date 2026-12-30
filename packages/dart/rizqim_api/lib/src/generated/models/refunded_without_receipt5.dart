// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunded_without_receipt5.g.dart';

@JsonSerializable()
class RefundedWithoutReceipt5 {
  const RefundedWithoutReceipt5({required this.count, required this.amount});

  factory RefundedWithoutReceipt5.fromJson(Map<String, Object?> json) =>
      _$RefundedWithoutReceipt5FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$RefundedWithoutReceipt5ToJson(this);
}
