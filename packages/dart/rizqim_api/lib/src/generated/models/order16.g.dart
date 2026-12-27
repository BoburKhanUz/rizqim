// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order16.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Order16 _$Order16FromJson(Map<String, dynamic> json) => Order16(
  uuid: json['uuid'] as String,
  status: json['status'] as String,
  version: (json['version'] as num).toInt(),
  closedAt: json['closed_at'] as String?,
);

Map<String, dynamic> _$Order16ToJson(Order16 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'status': instance.status,
  'version': instance.version,
  'closed_at': instance.closedAt,
};
