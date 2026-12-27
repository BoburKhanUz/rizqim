// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data123.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data123 _$Data123FromJson(Map<String, dynamic> json) => Data123(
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

Map<String, dynamic> _$Data123ToJson(Data123 instance) => <String, dynamic>{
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
