// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data170.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data170 _$Data170FromJson(Map<String, dynamic> json) => Data170(
  target: json['target'] as String,
  targetId: (json['target_id'] as num).toInt(),
  name: json['name'] as String,
  yieldUnit: json['yield_unit'] as String,
  yieldInBatchUnits: json['yield_in_batch_units'] as bool,
  recipe: json['recipe'] == null
      ? null
      : Recipe4.fromJson(json['recipe'] as Map<String, dynamic>),
  inherited: json['inherited'] == null
      ? null
      : Inherited4.fromJson(json['inherited'] as Map<String, dynamic>),
  versions: (json['versions'] as List<dynamic>)
      .map((e) => Versions4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data170ToJson(Data170 instance) => <String, dynamic>{
  'target': instance.target,
  'target_id': instance.targetId,
  'name': instance.name,
  'yield_unit': instance.yieldUnit,
  'yield_in_batch_units': instance.yieldInBatchUnits,
  'recipe': instance.recipe,
  'inherited': instance.inherited,
  'versions': instance.versions,
};
