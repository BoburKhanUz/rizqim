// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'points.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Points _$PointsFromJson(Map<String, dynamic> json) => Points(
  t: DateTime.parse(json['t'] as String),
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  acc: json['acc'] as num,
  spd: json['spd'] as num?,
  hdg: json['hdg'] as num?,
  bat: (json['bat'] as num?)?.toInt(),
  mock: json['mock'] as bool?,
);

Map<String, dynamic> _$PointsToJson(Points instance) => <String, dynamic>{
  't': instance.t.toIso8601String(),
  'lat': instance.lat,
  'lng': instance.lng,
  'acc': instance.acc,
  'spd': instance.spd,
  'hdg': instance.hdg,
  'bat': instance.bat,
  'mock': instance.mock,
};
