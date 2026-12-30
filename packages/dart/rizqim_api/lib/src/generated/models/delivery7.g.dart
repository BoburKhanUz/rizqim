// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delivery7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Delivery7 _$Delivery7FromJson(Map<String, dynamic> json) => Delivery7(
  address: json['address'] as String?,
  latitude: json['latitude'] as num?,
  longitude: json['longitude'] as num?,
  zoneName: json['zone_name'] as String?,
  distanceKm: json['distance_km'] as num?,
);

Map<String, dynamic> _$Delivery7ToJson(Delivery7 instance) => <String, dynamic>{
  'address': instance.address,
  'latitude': instance.latitude,
  'longitude': instance.longitude,
  'zone_name': instance.zoneName,
  'distance_km': instance.distanceKm,
};
