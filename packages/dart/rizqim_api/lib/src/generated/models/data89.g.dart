// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data89.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data89 _$Data89FromJson(Map<String, dynamic> json) => Data89(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data89ToJson(Data89 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
