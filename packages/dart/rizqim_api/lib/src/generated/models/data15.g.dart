// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data15.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data15 _$Data15FromJson(Map<String, dynamic> json) => Data15(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$Data15ToJson(Data15 instance) => <String, dynamic>{
  'state': instance.state,
  'expires_at': instance.expiresAt,
  'passed_at': instance.passedAt,
};
