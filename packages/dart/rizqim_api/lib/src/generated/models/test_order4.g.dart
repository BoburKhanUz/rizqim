// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder4 _$TestOrder4FromJson(Map<String, dynamic> json) => TestOrder4(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder4ToJson(TestOrder4 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
