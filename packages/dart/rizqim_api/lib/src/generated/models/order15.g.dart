// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order15.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Order15 _$Order15FromJson(Map<String, dynamic> json) => Order15(
  uuid: json['uuid'] as String,
  status: json['status'] as String,
  version: (json['version'] as num).toInt(),
  closedAt: json['closed_at'] as String?,
);

Map<String, dynamic> _$Order15ToJson(Order15 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'status': instance.status,
  'version': instance.version,
  'closed_at': instance.closedAt,
};
