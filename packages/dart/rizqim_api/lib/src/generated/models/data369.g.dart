// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data369.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data369 _$Data369FromJson(Map<String, dynamic> json) => Data369(
  token: json['token'] as String,
  permission: json['permission'] as String,
  expiresAt: json['expires_at'] as String,
  approvedBy: ApprovedBy6.fromJson(json['approved_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data369ToJson(Data369 instance) => <String, dynamic>{
  'token': instance.token,
  'permission': instance.permission,
  'expires_at': instance.expiresAt,
  'approved_by': instance.approvedBy,
};
