// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder5 _$TestOrder5FromJson(Map<String, dynamic> json) => TestOrder5(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder5ToJson(TestOrder5 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
