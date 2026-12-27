// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data22.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data22 _$Data22FromJson(Map<String, dynamic> json) => Data22(
  address: json['address'] as String,
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  district: json['district'] as String?,
  region: json['region'] as String?,
);

Map<String, dynamic> _$Data22ToJson(Data22 instance) => <String, dynamic>{
  'address': instance.address,
  'lat': instance.lat,
  'lng': instance.lng,
  'district': instance.district,
  'region': instance.region,
};
