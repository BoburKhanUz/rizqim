// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data4 _$Data4FromJson(Map<String, dynamic> json) => Data4(
  available: json['available'] as bool,
  requested: json['requested'] as bool,
  lat: json['lat'] as String,
  lng: json['lng'] as String,
  createdAt: json['created_at'] as String?,
);

Map<String, dynamic> _$Data4ToJson(Data4 instance) => <String, dynamic>{
  'available': instance.available,
  'requested': instance.requested,
  'lat': instance.lat,
  'lng': instance.lng,
  'created_at': instance.createdAt,
};
