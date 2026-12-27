// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Device13 _$Device13FromJson(Map<String, dynamic> json) => Device13(
  uuid: json['uuid'] as String,
  type: json['type'] as String,
  name: json['name'] as String?,
  isPrintingDevice: json['is_printing_device'] as bool,
);

Map<String, dynamic> _$Device13ToJson(Device13 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'type': instance.type,
  'name': instance.name,
  'is_printing_device': instance.isPrintingDevice,
};
