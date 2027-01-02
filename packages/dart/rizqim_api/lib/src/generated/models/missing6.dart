// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_missing.dart';

part 'missing6.g.dart';

@JsonSerializable()
class Missing6 {
  const Missing6({required this.key, required this.label});

  factory Missing6.fromJson(Map<String, Object?> json) =>
      _$Missing6FromJson(json);

  final AgentPlaceMissing key;
  final String label;

  Map<String, Object?> toJson() => _$Missing6ToJson(this);
}
