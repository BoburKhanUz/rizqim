// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data147.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data147 _$Data147FromJson(Map<String, dynamic> json) => Data147(
  saved: json['saved'] as bool,
  target: json['target'] as String,
  targetId: (json['target_id'] as num).toInt(),
  name: json['name'] as String,
  yieldUnit: json['yield_unit'] as String,
  yieldInBatchUnits: json['yield_in_batch_units'] as bool,
  recipe: json['recipe'] == null
      ? null
      : Recipe.fromJson(json['recipe'] as Map<String, dynamic>),
  inherited: json['inherited'] == null
      ? null
      : Inherited.fromJson(json['inherited'] as Map<String, dynamic>),
  versions: (json['versions'] as List<dynamic>)
      .map((e) => Versions.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data147ToJson(Data147 instance) => <String, dynamic>{
  'saved': instance.saved,
  'target': instance.target,
  'target_id': instance.targetId,
  'name': instance.name,
  'yield_unit': instance.yieldUnit,
  'yield_in_batch_units': instance.yieldInBatchUnits,
  'recipe': instance.recipe,
  'inherited': instance.inherited,
  'versions': instance.versions,
};
