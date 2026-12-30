// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order20.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Order20 _$Order20FromJson(Map<String, dynamic> json) => Order20(
  uuid: json['uuid'] as String,
  status: json['status'] as String,
  version: (json['version'] as num).toInt(),
  closedAt: json['closed_at'] as String?,
);

Map<String, dynamic> _$Order20ToJson(Order20 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'status': instance.status,
  'version': instance.version,
  'closed_at': instance.closedAt,
};
