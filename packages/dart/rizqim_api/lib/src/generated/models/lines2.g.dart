// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines2 _$Lines2FromJson(Map<String, dynamic> json) => Lines2(
  name: json['name'] as String,
  ingredientId: (json['ingredient_id'] as num?)?.toInt(),
  exists: json['exists'] as bool,
  quantity: json['quantity'] as String,
  unit: json['unit'] as String,
  baseUnit: json['base_unit'] as String,
  unitConflict: json['unit_conflict'] as bool,
);

Map<String, dynamic> _$Lines2ToJson(Lines2 instance) => <String, dynamic>{
  'name': instance.name,
  'ingredient_id': instance.ingredientId,
  'exists': instance.exists,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'base_unit': instance.baseUnit,
  'unit_conflict': instance.unitConflict,
};
