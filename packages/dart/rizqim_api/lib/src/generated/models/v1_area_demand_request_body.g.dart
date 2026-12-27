// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_area_demand_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1AreaDemandRequestBody _$V1AreaDemandRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1AreaDemandRequestBody(
  lat: json['lat'] as num,
  lng: json['lng'] as num,
  region: json['region'] as String?,
  district: json['district'] as String?,
);

Map<String, dynamic> _$V1AreaDemandRequestBodyToJson(
  V1AreaDemandRequestBody instance,
) => <String, dynamic>{
  'lat': instance.lat,
  'lng': instance.lng,
  'region': instance.region,
  'district': instance.district,
};
