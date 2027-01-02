// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_test_state.dart';

part 'test_order9.g.dart';

@JsonSerializable()
class TestOrder9 {
  const TestOrder9({
    required this.state,
    required this.expiresAt,
    required this.passedAt,
  });

  factory TestOrder9.fromJson(Map<String, Object?> json) =>
      _$TestOrder9FromJson(json);

  final AgentTestState state;
  @JsonKey(name: 'expires_at')
  final String? expiresAt;
  @JsonKey(name: 'passed_at')
  final String? passedAt;

  Map<String, Object?> toJson() => _$TestOrder9ToJson(this);
}
