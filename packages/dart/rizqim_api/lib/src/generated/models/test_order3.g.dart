// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder3 _$TestOrder3FromJson(Map<String, dynamic> json) => TestOrder3(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder3ToJson(TestOrder3 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
