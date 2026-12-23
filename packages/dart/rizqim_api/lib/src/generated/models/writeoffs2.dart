// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines34.dart';

part 'writeoffs2.g.dart';

@JsonSerializable()
class Writeoffs2 {
  const Writeoffs2({
    required this.uuid,
    required this.branchId,
    required this.reason,
    required this.reasonLabel,
    required this.note,
    required this.writtenAt,
    required this.createdByName,
    required this.voidedAt,
    required this.voidedByName,
    required this.voidReason,
    required this.lines,
    this.totalAmount,
    this.totalAmountPartial,
  });

  factory Writeoffs2.fromJson(Map<String, Object?> json) =>
      _$Writeoffs2FromJson(json);

  final String uuid;
  @JsonKey(name: 'branch_id')
  final int branchId;
  final String reason;
  @JsonKey(name: 'reason_label')
  final String reasonLabel;
  final String? note;
  @JsonKey(name: 'written_at')
  final String writtenAt;
  @JsonKey(name: 'created_by_name')
  final String? createdByName;
  @JsonKey(name: 'voided_at')
  final String? voidedAt;
  @JsonKey(name: 'voided_by_name')
  final String? voidedByName;
  @JsonKey(name: 'void_reason')
  final String? voidReason;
  final List<Lines34> lines;
  @JsonKey(name: 'total_amount')
  final String? totalAmount;
  @JsonKey(name: 'total_amount_partial')
  final bool? totalAmountPartial;

  Map<String, Object?> toJson() => _$Writeoffs2ToJson(this);
}
