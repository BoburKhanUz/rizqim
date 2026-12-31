// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingredients4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ingredients4 _$Ingredients4FromJson(Map<String, dynamic> json) => Ingredients4(
  name: json['name'] as String,
  unit: Unit2.fromJson(json['unit'] as String),
  perKg: json['per_kg'] as num,
  key: json['key'] as String?,
);

Map<String, dynamic> _$Ingredients4ToJson(Ingredients4 instance) =>
    <String, dynamic>{
      'key': instance.key,
      'name': instance.name,
      'unit': instance.unit,
      'per_kg': instance.perKg,
    };
