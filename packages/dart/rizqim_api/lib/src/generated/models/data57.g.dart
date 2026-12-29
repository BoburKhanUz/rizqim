// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data57.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data57 _$Data57FromJson(Map<String, dynamic> json) => Data57(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data57ToJson(Data57 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
