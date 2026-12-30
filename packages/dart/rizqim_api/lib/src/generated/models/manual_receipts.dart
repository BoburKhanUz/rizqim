// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'manual_receipts.g.dart';

@JsonSerializable()
class ManualReceipts {
  const ManualReceipts({required this.count, required this.amount});

  factory ManualReceipts.fromJson(Map<String, Object?> json) =>
      _$ManualReceiptsFromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$ManualReceiptsToJson(this);
}
