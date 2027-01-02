// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder9 _$TestOrder9FromJson(Map<String, dynamic> json) => TestOrder9(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder9ToJson(TestOrder9 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
