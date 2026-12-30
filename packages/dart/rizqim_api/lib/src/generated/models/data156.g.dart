// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data156.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data156 _$Data156FromJson(Map<String, dynamic> json) => Data156(
  code: json['code'] as String,
  expiresAt: json['expires_at'] as String,
  type: json['type'] as String,
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data156ToJson(Data156 instance) => <String, dynamic>{
  'code': instance.code,
  'expires_at': instance.expiresAt,
  'type': instance.type,
  'branch_id': instance.branchId,
};
