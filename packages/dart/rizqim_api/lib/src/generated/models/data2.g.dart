// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data2 _$Data2FromJson(Map<String, dynamic> json) => Data2(
  available: json['available'] as bool,
  requested: json['requested'] as bool,
  lat: json['lat'] as String,
  lng: json['lng'] as String,
  createdAt: json['created_at'] as String?,
);

Map<String, dynamic> _$Data2ToJson(Data2 instance) => <String, dynamic>{
  'available': instance.available,
  'requested': instance.requested,
  'lat': instance.lat,
  'lng': instance.lng,
  'created_at': instance.createdAt,
};
