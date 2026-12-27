// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data325.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data325 _$Data325FromJson(Map<String, dynamic> json) => Data325(
  token: json['token'] as String,
  permission: json['permission'] as String,
  expiresAt: json['expires_at'] as String,
  approvedBy: ApprovedBy.fromJson(json['approved_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data325ToJson(Data325 instance) => <String, dynamic>{
  'token': instance.token,
  'permission': instance.permission,
  'expires_at': instance.expiresAt,
  'approved_by': instance.approvedBy,
};
