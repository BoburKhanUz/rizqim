// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sandbox_lost_answer.dart';

part 'sandbox.g.dart';

@JsonSerializable()
class Sandbox {
  const Sandbox({
    required this.latencyMs,
    required this.failAttempts,
    required this.failureRate,
    required this.reject,
    this.rejectMxik,
    this.loseAnswer,
    this.loseAnswerAttempts,
    this.statusDown,
  });

  factory Sandbox.fromJson(Map<String, Object?> json) =>
      _$SandboxFromJson(json);

  @JsonKey(name: 'latency_ms')
  final int latencyMs;
  @JsonKey(name: 'fail_attempts')
  final int failAttempts;
  @JsonKey(name: 'failure_rate')
  final int failureRate;
  final bool reject;
  @JsonKey(name: 'reject_mxik')
  final List<String>? rejectMxik;
  @JsonKey(name: 'lose_answer')
  final SandboxLostAnswer? loseAnswer;
  @JsonKey(name: 'lose_answer_attempts')
  final int? loseAnswerAttempts;
  @JsonKey(name: 'status_down')
  final bool? statusDown;

  Map<String, Object?> toJson() => _$SandboxToJson(this);
}
