// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder8 _$TestOrder8FromJson(Map<String, dynamic> json) => TestOrder8(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder8ToJson(TestOrder8 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
