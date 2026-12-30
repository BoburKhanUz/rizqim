// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data150.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data150 _$Data150FromJson(Map<String, dynamic> json) => Data150(
  saved: json['saved'] as bool,
  target: json['target'] as String,
  targetId: (json['target_id'] as num).toInt(),
  name: json['name'] as String,
  yieldUnit: json['yield_unit'] as String,
  yieldInBatchUnits: json['yield_in_batch_units'] as bool,
  recipe: json['recipe'] == null
      ? null
      : Recipe3.fromJson(json['recipe'] as Map<String, dynamic>),
  inherited: json['inherited'] == null
      ? null
      : Inherited3.fromJson(json['inherited'] as Map<String, dynamic>),
  versions: (json['versions'] as List<dynamic>)
      .map((e) => Versions3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data150ToJson(Data150 instance) => <String, dynamic>{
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
