// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branch2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Branch2 _$Branch2FromJson(Map<String, dynamic> json) => Branch2(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  distanceKm: json['distance_km'] as num,
);

Map<String, dynamic> _$Branch2ToJson(Branch2 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'distance_km': instance.distanceKm,
};
