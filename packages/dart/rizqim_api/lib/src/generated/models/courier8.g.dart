// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'courier8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Courier8 _$Courier8FromJson(Map<String, dynamic> json) => Courier8(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  phone: json['phone'] as String?,
  store: json['store'],
  branch: json['branch'],
  permissions: (json['permissions'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  kind: json['kind'] as String,
  state: FleetCourierState.fromJson(json['state'] as String),
);

Map<String, dynamic> _$Courier8ToJson(Courier8 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'phone': instance.phone,
  'store': instance.store,
  'branch': instance.branch,
  'permissions': instance.permissions,
  'kind': instance.kind,
  'state': instance.state,
};
