// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunded_without_receipt.g.dart';

@JsonSerializable()
class RefundedWithoutReceipt {
  const RefundedWithoutReceipt({required this.count, required this.amount});

  factory RefundedWithoutReceipt.fromJson(Map<String, Object?> json) =>
      _$RefundedWithoutReceiptFromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$RefundedWithoutReceiptToJson(this);
}
