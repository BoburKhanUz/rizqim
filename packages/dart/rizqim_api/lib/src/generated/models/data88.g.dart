// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data88.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data88 _$Data88FromJson(Map<String, dynamic> json) => Data88(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data88ToJson(Data88 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
