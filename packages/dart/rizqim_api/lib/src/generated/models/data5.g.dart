// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data5 _$Data5FromJson(Map<String, dynamic> json) => Data5(
  available: json['available'] as bool,
  requested: json['requested'] as bool,
  lat: json['lat'] as String,
  lng: json['lng'] as String,
  createdAt: json['created_at'] as String?,
);

Map<String, dynamic> _$Data5ToJson(Data5 instance) => <String, dynamic>{
  'available': instance.available,
  'requested': instance.requested,
  'lat': instance.lat,
  'lng': instance.lng,
  'created_at': instance.createdAt,
};
