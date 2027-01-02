// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data70.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data70 _$Data70FromJson(Map<String, dynamic> json) => Data70(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data70ToJson(Data70 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
