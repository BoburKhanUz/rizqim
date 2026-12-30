// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'manual_receipts5.g.dart';

@JsonSerializable()
class ManualReceipts5 {
  const ManualReceipts5({required this.count, required this.amount});

  factory ManualReceipts5.fromJson(Map<String, Object?> json) =>
      _$ManualReceipts5FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$ManualReceipts5ToJson(this);
}
