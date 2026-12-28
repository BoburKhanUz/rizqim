// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data58.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data58 _$Data58FromJson(Map<String, dynamic> json) => Data58(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data58ToJson(Data58 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
