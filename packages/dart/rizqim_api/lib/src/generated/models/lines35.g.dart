// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines35.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines35 _$Lines35FromJson(Map<String, dynamic> json) => Lines35(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String?,
  baseUnit: json['base_unit'] as String?,
  quantity: json['quantity'] as String,
  amount: json['amount'] as String?,
  unitCost: json['unit_cost'] as String?,
);

Map<String, dynamic> _$Lines35ToJson(Lines35 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'quantity': instance.quantity,
  'amount': instance.amount,
  'unit_cost': instance.unitCost,
};
