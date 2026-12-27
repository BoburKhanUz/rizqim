// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data48.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data48 _$Data48FromJson(Map<String, dynamic> json) => Data48(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data48ToJson(Data48 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
