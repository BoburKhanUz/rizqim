// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delivery11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Delivery11 _$Delivery11FromJson(Map<String, dynamic> json) => Delivery11(
  address: json['address'] as String?,
  latitude: json['latitude'] as num?,
  longitude: json['longitude'] as num?,
  zoneName: json['zone_name'] as String?,
  distanceKm: json['distance_km'] as num?,
);

Map<String, dynamic> _$Delivery11ToJson(Delivery11 instance) =>
    <String, dynamic>{
      'address': instance.address,
      'latitude': instance.latitude,
      'longitude': instance.longitude,
      'zone_name': instance.zoneName,
      'distance_km': instance.distanceKm,
    };
