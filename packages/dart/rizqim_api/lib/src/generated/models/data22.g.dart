// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data22.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data22 _$Data22FromJson(Map<String, dynamic> json) => Data22(
  available: json['available'] as bool,
  requested: json['requested'] as bool,
  lat: json['lat'] as String,
  lng: json['lng'] as String,
  createdAt: json['created_at'] as String?,
);

Map<String, dynamic> _$Data22ToJson(Data22 instance) => <String, dynamic>{
  'available': instance.available,
  'requested': instance.requested,
  'lat': instance.lat,
  'lng': instance.lng,
  'created_at': instance.createdAt,
};
