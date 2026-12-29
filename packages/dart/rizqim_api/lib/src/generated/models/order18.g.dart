// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Order18 _$Order18FromJson(Map<String, dynamic> json) => Order18(
  uuid: json['uuid'] as String,
  status: json['status'] as String,
  version: (json['version'] as num).toInt(),
  closedAt: json['closed_at'] as String?,
);

Map<String, dynamic> _$Order18ToJson(Order18 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'status': instance.status,
  'version': instance.version,
  'closed_at': instance.closedAt,
};
