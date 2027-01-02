// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'point.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Point _$PointFromJson(Map<String, dynamic> json) => Point(
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
  seenLat: json['seen_lat'] as num?,
  seenLng: json['seen_lng'] as num?,
  seenAccuracyM: (json['seen_accuracy_m'] as num?)?.toInt(),
);

Map<String, dynamic> _$PointToJson(Point instance) => <String, dynamic>{
  'lat': instance.lat,
  'lng': instance.lng,
  'seen_lat': instance.seenLat,
  'seen_lng': instance.seenLng,
  'seen_accuracy_m': instance.seenAccuracyM,
};
