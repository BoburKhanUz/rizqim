// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'position.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Position _$PositionFromJson(Map<String, dynamic> json) => Position(
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  ageS: (json['age_s'] as num).toInt(),
);

Map<String, dynamic> _$PositionToJson(Position instance) => <String, dynamic>{
  'lat': instance.lat,
  'lng': instance.lng,
  'age_s': instance.ageS,
};
