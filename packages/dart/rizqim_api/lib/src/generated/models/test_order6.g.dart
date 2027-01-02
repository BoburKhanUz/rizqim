// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder6 _$TestOrder6FromJson(Map<String, dynamic> json) => TestOrder6(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder6ToJson(TestOrder6 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
