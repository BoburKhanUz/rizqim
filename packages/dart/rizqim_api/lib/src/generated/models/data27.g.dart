// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data27.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data27 _$Data27FromJson(Map<String, dynamic> json) => Data27(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data27ToJson(Data27 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
