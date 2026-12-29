// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order19.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Order19 _$Order19FromJson(Map<String, dynamic> json) => Order19(
  uuid: json['uuid'] as String,
  status: json['status'] as String,
  version: (json['version'] as num).toInt(),
  closedAt: json['closed_at'] as String?,
);

Map<String, dynamic> _$Order19ToJson(Order19 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'status': instance.status,
  'version': instance.version,
  'closed_at': instance.closedAt,
};
