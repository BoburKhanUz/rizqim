// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'test_order.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TestOrder _$TestOrderFromJson(Map<String, dynamic> json) => TestOrder(
  state: AgentTestState.fromJson(json['state'] as String),
  expiresAt: json['expires_at'] as String?,
  passedAt: json['passed_at'] as String?,
);

Map<String, dynamic> _$TestOrderToJson(TestOrder instance) => <String, dynamic>{
  'state': instance.state,
  'expires_at': instance.expiresAt,
  'passed_at': instance.passedAt,
};
