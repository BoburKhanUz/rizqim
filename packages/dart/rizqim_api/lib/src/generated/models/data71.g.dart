// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data71.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data71 _$Data71FromJson(Map<String, dynamic> json) => Data71(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data71ToJson(Data71 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
