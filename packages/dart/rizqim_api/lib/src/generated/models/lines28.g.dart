// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines28 _$Lines28FromJson(Map<String, dynamic> json) => Lines28(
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

Map<String, dynamic> _$Lines28ToJson(Lines28 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'counted': instance.counted,
  'expected': instance.expected,
  'difference': instance.difference,
  'entered_by': instance.enteredBy,
};
