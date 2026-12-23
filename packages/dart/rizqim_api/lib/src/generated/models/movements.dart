// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'movements.g.dart';

@JsonSerializable()
class Movements {
  const Movements({
    required this.id,
    required this.ingredientId,
    required this.ingredientName,
    required this.baseUnit,
    required this.kind,
    required this.kindLabel,
    required this.quantity,
    required this.quantityAfter,
    required this.occurredAt,
    required this.postedAt,
    required this.sourceType,
    required this.sourceId,
    required this.sourceUuid,
    required this.sourceLabel,
    required this.createdByName,
    required this.note,
    this.unitCost,
    this.amount,
    this.avgCostAfter,
  });

  factory Movements.fromJson(Map<String, Object?> json) =>
      _$MovementsFromJson(json);

  final int id;
  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  @JsonKey(name: 'ingredient_name')
  final String? ingredientName;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String kind;
  @JsonKey(name: 'kind_label')
  final String kindLabel;
  final String quantity;
  @JsonKey(name: 'quantity_after')
  final String quantityAfter;
  @JsonKey(name: 'occurred_at')
  final String occurredAt;
  @JsonKey(name: 'posted_at')
  final String postedAt;
  @JsonKey(name: 'source_type')
  final String sourceType;
  @JsonKey(name: 'source_id')
  final int sourceId;
  @JsonKey(name: 'source_uuid')
  final String? sourceUuid;
  @JsonKey(name: 'source_label')
  final String? sourceLabel;
  @JsonKey(name: 'created_by_name')
  final String? createdByName;
  final String? note;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;
  final String? amount;
  @JsonKey(name: 'avg_cost_after')
  final String? avgCostAfter;

  Map<String, Object?> toJson() => _$MovementsToJson(this);
}
