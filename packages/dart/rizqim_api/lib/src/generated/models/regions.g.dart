// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'regions.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Regions _$RegionsFromJson(Map<String, dynamic> json) => Regions(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  nameRu: json['name_ru'] as String?,
  isActive: json['is_active'] as bool,
);

Map<String, dynamic> _$RegionsToJson(Regions instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'name_ru': instance.nameRu,
  'is_active': instance.isActive,
};
