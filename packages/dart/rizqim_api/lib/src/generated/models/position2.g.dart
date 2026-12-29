// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'position2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Position2 _$Position2FromJson(Map<String, dynamic> json) => Position2(
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  ageS: (json['age_s'] as num).toInt(),
  visibleS: (json['visible_s'] as num).toInt(),
);

Map<String, dynamic> _$Position2ToJson(Position2 instance) => <String, dynamic>{
  'lat': instance.lat,
  'lng': instance.lng,
  'age_s': instance.ageS,
  'visible_s': instance.visibleS,
};
