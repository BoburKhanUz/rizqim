// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines23.dart';

part 'receipts.g.dart';

@JsonSerializable()
class Receipts {
  const Receipts({
    required this.uuid,
    required this.branchId,
    required this.receivedAt,
    required this.note,
    required this.createdByName,
    required this.cashMovementUuid,
    required this.cashMovementCategory,
    required this.voidedAt,
    required this.voidedByName,
    required this.voidReason,
    required this.lines,
    this.totalAmount,
  });

  factory Receipts.fromJson(Map<String, Object?> json) =>
      _$ReceiptsFromJson(json);

  final String uuid;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'received_at')
  final String receivedAt;
  final String? note;
  @JsonKey(name: 'created_by_name')
  final String? createdByName;
  @JsonKey(name: 'cash_movement_uuid')
  final String? cashMovementUuid;
  @JsonKey(name: 'cash_movement_category')
  final String? cashMovementCategory;
  @JsonKey(name: 'voided_at')
  final String? voidedAt;
  @JsonKey(name: 'voided_by_name')
  final String? voidedByName;
  @JsonKey(name: 'void_reason')
  final String? voidReason;
  final List<Lines23> lines;
  @JsonKey(name: 'total_amount')
  final String? totalAmount;

  Map<String, Object?> toJson() => _$ReceiptsToJson(this);
}
