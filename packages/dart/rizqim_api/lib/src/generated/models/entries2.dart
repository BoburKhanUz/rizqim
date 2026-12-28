// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'cash_entry_type.dart';

part 'entries2.g.dart';

@JsonSerializable()
class Entries2 {
  const Entries2({
    required this.uuid,
    required this.type,
    required this.amount,
    required this.balanceAfter,
    required this.orderCode,
    required this.orderUuid,
    required this.note,
    required this.createdAt,
  });

  factory Entries2.fromJson(Map<String, Object?> json) =>
      _$Entries2FromJson(json);

  final String uuid;
  final CashEntryType type;
  final String amount;
  @JsonKey(name: 'balance_after')
  final String balanceAfter;
  @JsonKey(name: 'order_code')
  final String? orderCode;
  @JsonKey(name: 'order_uuid')
  final String? orderUuid;
  final String? note;
  @JsonKey(name: 'created_at')
  final String createdAt;

  Map<String, Object?> toJson() => _$Entries2ToJson(this);
}
