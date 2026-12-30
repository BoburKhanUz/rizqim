// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'manual_receipts4.g.dart';

@JsonSerializable()
class ManualReceipts4 {
  const ManualReceipts4({required this.count, required this.amount});

  factory ManualReceipts4.fromJson(Map<String, Object?> json) =>
      _$ManualReceipts4FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$ManualReceipts4ToJson(this);
}
