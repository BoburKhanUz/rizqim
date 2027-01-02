// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder2 _$TestOrder2FromJson(Map<String, dynamic> json) => TestOrder2(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder2ToJson(TestOrder2 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
