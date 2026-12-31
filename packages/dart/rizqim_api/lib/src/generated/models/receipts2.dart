// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines38.dart';

part 'receipts2.g.dart';

@JsonSerializable()
class Receipts2 {
  const Receipts2({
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
    required this.documentNumber,
    required this.documentDate,
    required this.supplier,
    required this.lines,
    this.totalAmount,
  });

  factory Receipts2.fromJson(Map<String, Object?> json) =>
      _$Receipts2FromJson(json);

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
  @JsonKey(name: 'document_number')
  final String? documentNumber;
  @JsonKey(name: 'document_date')
  final String? documentDate;
  final String? supplier;
  final List<Lines38> lines;
  @JsonKey(name: 'total_amount')
  final String? totalAmount;

  Map<String, Object?> toJson() => _$Receipts2ToJson(this);
}
