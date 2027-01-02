// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_missing.dart';

part 'missing2.g.dart';

@JsonSerializable()
class Missing2 {
  const Missing2({required this.key, required this.label});

  factory Missing2.fromJson(Map<String, Object?> json) =>
      _$Missing2FromJson(json);

  final AgentPlaceMissing key;
  final String label;

  Map<String, Object?> toJson() => _$Missing2ToJson(this);
}
