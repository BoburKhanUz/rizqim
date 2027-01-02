// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder10 _$TestOrder10FromJson(Map<String, dynamic> json) => TestOrder10(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrder10ToJson(TestOrder10 instance) =>
    <String, dynamic>{
      'state': instance.state,
      'expires_at': instance.expiresAt,
      'passed_at': instance.passedAt,
    };
