// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data304.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data304 _$Data304FromJson(Map<String, dynamic> json) => Data304(
  token: json['token'] as String,
  permission: json['permission'] as String,
  expiresAt: json['expires_at'] as String,
  approvedBy: ApprovedBy.fromJson(json['approved_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data304ToJson(Data304 instance) => <String, dynamic>{
  'token': instance.token,
  'permission': instance.permission,
  'expires_at': instance.expiresAt,
  'approved_by': instance.approvedBy,
};
