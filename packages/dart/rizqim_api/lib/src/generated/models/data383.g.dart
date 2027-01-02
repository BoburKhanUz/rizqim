// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data383.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data383 _$Data383FromJson(Map<String, dynamic> json) => Data383(
  token: json['token'] as String,
  permission: json['permission'] as String,
  expiresAt: json['expires_at'] as String,
  approvedBy: ApprovedBy6.fromJson(json['approved_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data383ToJson(Data383 instance) => <String, dynamic>{
  'token': instance.token,
  'permission': instance.permission,
  'expires_at': instance.expiresAt,
  'approved_by': instance.approvedBy,
};
