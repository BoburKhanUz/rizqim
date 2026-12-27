// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Device6 _$Device6FromJson(Map<String, dynamic> json) => Device6(
  type: json['type'] == null ? null : Type2.fromJson(json['type'] as String),
  uuid: json['uuid'] as String?,
  name: json['name'] as String?,
  platform: json['platform'] as String?,
  appVersion: json['app_version'] as String?,
  pushToken: json['push_token'] as String?,
);

Map<String, dynamic> _$Device6ToJson(Device6 instance) => <String, dynamic>{
  'type': instance.type,
  'uuid': instance.uuid,
  'name': instance.name,
  'platform': instance.platform,
  'app_version': instance.appVersion,
  'push_token': instance.pushToken,
};
