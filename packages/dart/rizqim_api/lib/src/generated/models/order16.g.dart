// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order16.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Order16 _$Order16FromJson(Map<String, dynamic> json) => Order16(
  uuid: json['uuid'] as String,
  localNumber: json['local_number'] as String?,
  shortCode: json['short_code'] as String?,
  tableRef: json['table_ref'] as String?,
  status: json['status'] as String,
);

Map<String, dynamic> _$Order16ToJson(Order16 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'local_number': instance.localNumber,
  'short_code': instance.shortCode,
  'table_ref': instance.tableRef,
  'status': instance.status,
};
