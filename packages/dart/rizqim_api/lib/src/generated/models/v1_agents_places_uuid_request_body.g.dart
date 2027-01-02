// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_agents_places_uuid_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1AgentsPlacesUuidRequestBody _$V1AgentsPlacesUuidRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1AgentsPlacesUuidRequestBody(
  version: (json['version'] as num?)?.toInt(),
  name: json['name'] as String?,
  kind: json['kind'] == null
      ? null
      : StoreFormat.fromJson(json['kind'] as String),
  point: json['point'] == null
      ? null
      : Point.fromJson(json['point'] as Map<String, dynamic>),
  address: json['address'] as String?,
  districtId: (json['district_id'] as num?)?.toInt(),
  ownerName: json['owner_name'] as String?,
  ownerPhone: json['owner_phone'] as String?,
  tin: json['tin'] as String?,
  menu: (json['menu'] as List<dynamic>?)
      ?.map((e) => Menu3.fromJson(e as Map<String, dynamic>))
      .toList(),
  work: json['work'] == null
      ? null
      : Work3.fromJson(json['work'] as Map<String, dynamic>),
);

Map<String, dynamic> _$V1AgentsPlacesUuidRequestBodyToJson(
  V1AgentsPlacesUuidRequestBody instance,
) => <String, dynamic>{
  'version': instance.version,
  'name': instance.name,
  'kind': instance.kind,
  'point': instance.point,
  'address': instance.address,
  'district_id': instance.districtId,
  'owner_name': instance.ownerName,
  'owner_phone': instance.ownerPhone,
  'tin': instance.tin,
  'menu': instance.menu,
  'work': instance.work,
};
