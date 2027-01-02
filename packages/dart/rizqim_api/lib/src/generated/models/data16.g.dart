// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data16.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data16 _$Data16FromJson(Map<String, dynamic> json) => Data16(
  token: json['token'] as String?,
  expiresAt: json['expires_at'] as String?,
  agent: json['agent'] == null
      ? null
      : Agent.fromJson(json['agent'] as Map<String, dynamic>),
  needsConsent: json['needs_consent'] == null
      ? null
      : NeedsConsent.fromJson(json['needs_consent'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data16ToJson(Data16 instance) => <String, dynamic>{
  'token': instance.token,
  'expires_at': instance.expiresAt,
  'agent': instance.agent,
  'needs_consent': instance.needsConsent,
};
