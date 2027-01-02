// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data11 _$Data11FromJson(Map<String, dynamic> json) => Data11(
  submittedAt: json['submitted_at'] as String?,
  name: json['name'] as String,
  kind: StoreFormat.fromJson(json['kind'] as String),
  kindLabel: json['kind_label'] as String,
  address: json['address'] as String?,
  district: json['district'] == null
      ? null
      : District8.fromJson(json['district'] as Map<String, dynamic>),
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
  step: AgentPlaceStep.fromJson(json['step'] as String),
  stepLabel: json['step_label'] as String,
  reservedUntil: json['reserved_until'] as String?,
  uuid: json['uuid'] as String,
  returnedAt: json['returned_at'] as String?,
  returnReason: json['return_reason'] as String?,
  updatedAt: json['updated_at'] as String?,
  contacted: json['contacted'] as bool,
  version: (json['version'] as num).toInt(),
  editable: json['editable'] as bool,
  ownerName: json['owner_name'] as String?,
  ownerPhone: json['owner_phone'] as String?,
  tin: json['tin'] as String?,
  createdAt: json['created_at'] as String?,
  work: json['work'] == null
      ? null
      : Work7.fromJson(json['work'] as Map<String, dynamic>),
  photoAt: json['photo_at'] as String?,
  standPhotoAt: json['stand_photo_at'] as String?,
  consent: Consent6.fromJson(json['consent'] as Map<String, dynamic>),
  missing: (json['missing'] as List<dynamic>)
      .map((e) => Missing6.fromJson(e as Map<String, dynamic>))
      .toList(),
  checks: json['checks'] == null
      ? null
      : Checks6.fromJson(json['checks'] as Map<String, dynamic>),
  callPhone: json['call_phone'] as String?,
  posWanted: json['pos_wanted'] as bool,
  fromSite: json['from_site'] as bool,
  dueOn: json['due_on'] as String?,
  events: (json['events'] as List<dynamic>)
      .map((e) => Events6.fromJson(e as Map<String, dynamic>))
      .toList(),
  menu: (json['menu'] as List<dynamic>)
      .map((e) => Menu7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data11ToJson(Data11 instance) => <String, dynamic>{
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
  'version': instance.version,
  'editable': instance.editable,
  'owner_name': instance.ownerName,
  'owner_phone': instance.ownerPhone,
  'tin': instance.tin,
  'menu': instance.menu,
  'work': instance.work,
  'photo_at': instance.photoAt,
  'stand_photo_at': instance.standPhotoAt,
  'consent': instance.consent,
  'missing': instance.missing,
  'checks': instance.checks,
  'call_phone': instance.callPhone,
  'pos_wanted': instance.posWanted,
  'from_site': instance.fromSite,
  'due_on': instance.dueOn,
  'events': instance.events,
  'created_at': instance.createdAt,
};
