// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines26.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines26 _$Lines26FromJson(Map<String, dynamic> json) => Lines26(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String?,
  baseUnit: json['base_unit'] as String?,
  counted: json['counted'] as String,
  expected: json['expected'] as String,
  difference: json['difference'] as String,
  enteredBy: json['entered_by'] == null
      ? null
      : EnteredBy3.fromJson(json['entered_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Lines26ToJson(Lines26 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'counted': instance.counted,
  'expected': instance.expected,
  'difference': instance.difference,
  'entered_by': instance.enteredBy,
};
