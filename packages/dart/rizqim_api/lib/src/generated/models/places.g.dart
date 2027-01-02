// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'places.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Places _$PlacesFromJson(Map<String, dynamic> json) => Places(
  uuid: json['uuid'] as String,
  name: json['name'] as String,
  kind: StoreFormat.fromJson(json['kind'] as String),
  kindLabel: json['kind_label'] as String,
  address: json['address'] as String?,
  district: json['district'] == null
      ? null
      : District2.fromJson(json['district'] as Map<String, dynamic>),
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
  step: AgentPlaceStep.fromJson(json['step'] as String),
  stepLabel: json['step_label'] as String,
  reservedUntil: json['reserved_until'] as String?,
  submittedAt: json['submitted_at'] as String?,
  returnedAt: json['returned_at'] as String?,
  returnReason: json['return_reason'] as String?,
  updatedAt: json['updated_at'] as String?,
  contacted: json['contacted'] as bool,
);

Map<String, dynamic> _$PlacesToJson(Places instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'name': instance.name,
  'kind': instance.kind,
  'kind_label': instance.kindLabel,
  'address': instance.address,
  'district': instance.district,
  'lat': instance.lat,
  'lng': instance.lng,
  'step': instance.step,
  'step_label': instance.stepLabel,
  'reserved_until': instance.reservedUntil,
  'submitted_at': instance.submittedAt,
  'returned_at': instance.returnedAt,
  'return_reason': instance.returnReason,
  'updated_at': instance.updatedAt,
  'contacted': instance.contacted,
};
