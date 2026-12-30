// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delivery6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Delivery6 _$Delivery6FromJson(Map<String, dynamic> json) => Delivery6(
  address: json['address'] as String?,
  latitude: json['latitude'] as num?,
  longitude: json['longitude'] as num?,
  zoneName: json['zone_name'] as String?,
  distanceKm: json['distance_km'] as num?,
);

Map<String, dynamic> _$Delivery6ToJson(Delivery6 instance) => <String, dynamic>{
  'address': instance.address,
  'latitude': instance.latitude,
  'longitude': instance.longitude,
  'zone_name': instance.zoneName,
  'distance_km': instance.distanceKm,
};
