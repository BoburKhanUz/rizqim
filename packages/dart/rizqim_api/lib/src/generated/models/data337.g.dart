// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data337.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data337 _$Data337FromJson(Map<String, dynamic> json) => Data337(
  token: json['token'] as String,
  permission: json['permission'] as String,
  expiresAt: json['expires_at'] as String,
  approvedBy: ApprovedBy.fromJson(json['approved_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data337ToJson(Data337 instance) => <String, dynamic>{
  'token': instance.token,
  'permission': instance.permission,
  'expires_at': instance.expiresAt,
  'approved_by': instance.approvedBy,
};
