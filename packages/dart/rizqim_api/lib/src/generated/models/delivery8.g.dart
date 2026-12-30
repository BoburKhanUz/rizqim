// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delivery8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Delivery8 _$Delivery8FromJson(Map<String, dynamic> json) => Delivery8(
  address: json['address'] as String?,
  latitude: json['latitude'] as num?,
  longitude: json['longitude'] as num?,
  zoneName: json['zone_name'] as String?,
  distanceKm: json['distance_km'] as num?,
);

Map<String, dynamic> _$Delivery8ToJson(Delivery8 instance) => <String, dynamic>{
  'address': instance.address,
  'latitude': instance.latitude,
  'longitude': instance.longitude,
  'zone_name': instance.zoneName,
  'distance_km': instance.distanceKm,
};
