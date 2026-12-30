// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branches4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Branches4 _$Branches4FromJson(Map<String, dynamic> json) => Branches4(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  works: json['works'] as bool,
  hasPoint: json['has_point'] as bool,
  radiusKm: json['radius_km'] as num,
  tariff: json['tariff'] == null
      ? null
      : Tariff2.fromJson(json['tariff'] as Map<String, dynamic>),
  table: (json['table'] as List<dynamic>?)
      ?.map((e) => Table2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Branches4ToJson(Branches4 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'works': instance.works,
  'has_point': instance.hasPoint,
  'radius_km': instance.radiusKm,
  'tariff': instance.tariff,
  'table': instance.table,
};
