// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data401.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data401 _$Data401FromJson(Map<String, dynamic> json) => Data401(
  token: json['token'] as String,
  permission: json['permission'] as String,
  expiresAt: json['expires_at'] as String,
  approvedBy: ApprovedBy6.fromJson(json['approved_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data401ToJson(Data401 instance) => <String, dynamic>{
  'token': instance.token,
  'permission': instance.permission,
  'expires_at': instance.expiresAt,
  'approved_by': instance.approvedBy,
};
