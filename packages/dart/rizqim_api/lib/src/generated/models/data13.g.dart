// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data13 _$Data13FromJson(Map<String, dynamic> json) => Data13(
  submittedAt: json['submitted_at'] as String?,
  name: json['name'] as String,
  kind: StoreFormat.fromJson(json['kind'] as String),
  kindLabel: json['kind_label'] as String,
  address: json['address'] as String?,
  district: json['district'] == null
      ? null
      : District10.fromJson(json['district'] as Map<String, dynamic>),
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
  step: AgentPlaceStep.fromJson(json['step'] as String),
  stepLabel: json['step_label'] as String,
  reservedUntil: json['reserved_until'] as String?,
  uuid: json['uuid'] as String,
  returnedAt: json['returned_at'] as String?,
  returnReason: json['return_reason'] as String?,
  updatedAt: json['updated_at'] as String?,
  version: (json['version'] as num).toInt(),
  editable: json['editable'] as bool,
  ownerName: json['owner_name'] as String?,
  ownerPhone: json['owner_phone'] as String?,
  tin: json['tin'] as String?,
  menu: (json['menu'] as List<dynamic>)
      .map((e) => Menu9.fromJson(e as Map<String, dynamic>))
      .toList(),
  createdAt: json['created_at'] as String?,
  photoAt: json['photo_at'] as String?,
  standPhotoAt: json['stand_photo_at'] as String?,
  consent: Consent8.fromJson(json['consent'] as Map<String, dynamic>),
  missing: (json['missing'] as List<dynamic>)
      .map((e) => Missing8.fromJson(e as Map<String, dynamic>))
      .toList(),
  checks: json['checks'] == null
      ? null
      : Checks8.fromJson(json['checks'] as Map<String, dynamic>),
  callPhone: json['call_phone'] as String?,
  posWanted: json['pos_wanted'] as bool,
  fromSite: json['from_site'] as bool,
  contacted: json['contacted'] as bool,
  dueOn: json['due_on'] as String?,
  events: (json['events'] as List<dynamic>)
      .map((e) => Events8.fromJson(e as Map<String, dynamic>))
      .toList(),
  work: json['work'] == null
      ? null
      : Work9.fromJson(json['work'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data13ToJson(Data13 instance) => <String, dynamic>{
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
  'contacted': instance.contacted,
  'due_on': instance.dueOn,
  'events': instance.events,
  'created_at': instance.createdAt,
};
