// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'movements.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Movements _$MovementsFromJson(Map<String, dynamic> json) => Movements(
  id: (json['id'] as num).toInt(),
  ingredientId: (json['ingredient_id'] as num).toInt(),
  ingredientName: json['ingredient_name'] as String?,
  baseUnit: json['base_unit'] as String?,
  kind: json['kind'] as String,
  kindLabel: json['kind_label'] as String,
  quantity: json['quantity'] as String,
  quantityAfter: json['quantity_after'] as String,
  occurredAt: json['occurred_at'] as String,
  postedAt: json['posted_at'] as String,
  sourceType: json['source_type'] as String,
  sourceId: (json['source_id'] as num).toInt(),
  sourceUuid: json['source_uuid'] as String?,
  sourceLabel: json['source_label'] as String?,
  createdByName: json['created_by_name'] as String?,
  note: json['note'] as String?,
  unitCost: json['unit_cost'] as String?,
  amount: json['amount'] as String?,
  avgCostAfter: json['avg_cost_after'] as String?,
);

Map<String, dynamic> _$MovementsToJson(Movements instance) => <String, dynamic>{
  'id': instance.id,
  'ingredient_id': instance.ingredientId,
  'ingredient_name': instance.ingredientName,
  'base_unit': instance.baseUnit,
  'kind': instance.kind,
  'kind_label': instance.kindLabel,
  'quantity': instance.quantity,
  'quantity_after': instance.quantityAfter,
  'occurred_at': instance.occurredAt,
  'posted_at': instance.postedAt,
  'source_type': instance.sourceType,
  'source_id': instance.sourceId,
  'source_uuid': instance.sourceUuid,
  'source_label': instance.sourceLabel,
  'created_by_name': instance.createdByName,
  'note': instance.note,
  'unit_cost': instance.unitCost,
  'amount': instance.amount,
  'avg_cost_after': instance.avgCostAfter,
};
