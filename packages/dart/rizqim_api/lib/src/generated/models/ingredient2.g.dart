// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingredient2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ingredient2 _$Ingredient2FromJson(Map<String, dynamic> json) => Ingredient2(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  baseUnit: json['base_unit'] as String?,
  kind: json['kind'] as String,
);

Map<String, dynamic> _$Ingredient2ToJson(Ingredient2 instance) =>
    <String, dynamic>{
      'id': instance.id,
      'name': instance.name,
      'base_unit': instance.baseUnit,
      'kind': instance.kind,
    };
