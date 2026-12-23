// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'balances.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Balances _$BalancesFromJson(Map<String, dynamic> json) => Balances(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String,
  baseUnit: json['base_unit'] as String?,
  archived: json['archived'] as bool,
  quantity: json['quantity'] as String,
  negative: json['negative'] as bool,
  moved: json['moved'] as bool,
  lastInAt: json['last_in_at'] as String?,
  lastMovementAt: json['last_movement_at'] as String?,
  minQuantity: json['min_quantity'] as String?,
  low: json['low'] as bool,
  daysLeft: json['days_left'] as String?,
  avgCost: json['avg_cost'] as String?,
  value: json['value'] as String?,
);

Map<String, dynamic> _$BalancesToJson(Balances instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'archived': instance.archived,
  'quantity': instance.quantity,
  'negative': instance.negative,
  'moved': instance.moved,
  'last_in_at': instance.lastInAt,
  'last_movement_at': instance.lastMovementAt,
  'min_quantity': instance.minQuantity,
  'low': instance.low,
  'days_left': instance.daysLeft,
  'avg_cost': instance.avgCost,
  'value': instance.value,
};
