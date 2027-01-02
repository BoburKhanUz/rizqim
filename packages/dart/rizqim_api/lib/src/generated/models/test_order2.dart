// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_test_state.dart';

part 'test_order2.g.dart';

@JsonSerializable()
class TestOrder2 {
  const TestOrder2({
    required this.state,
    required this.expiresAt,
    required this.passedAt,
  });

  factory TestOrder2.fromJson(Map<String, Object?> json) =>
      _$TestOrder2FromJson(json);

  final AgentTestState state;
  @JsonKey(name: 'expires_at')
  final String? expiresAt;
  @JsonKey(name: 'passed_at')
  final String? passedAt;

  Map<String, Object?> toJson() => _$TestOrder2ToJson(this);
}
