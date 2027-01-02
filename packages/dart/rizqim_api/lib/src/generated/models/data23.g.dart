// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data23.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data23 _$Data23FromJson(Map<String, dynamic> json) => Data23(
  available: json['available'] as bool,
  requested: json['requested'] as bool,
  lat: json['lat'] as String,
  lng: json['lng'] as String,
  createdAt: json['created_at'] as String?,
);

Map<String, dynamic> _$Data23ToJson(Data23 instance) => <String, dynamic>{
  'available': instance.available,
  'requested': instance.requested,
  'lat': instance.lat,
  'lng': instance.lng,
  'created_at': instance.createdAt,
};
