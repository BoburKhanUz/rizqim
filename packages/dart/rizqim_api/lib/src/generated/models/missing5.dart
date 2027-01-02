// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_missing.dart';

part 'missing5.g.dart';

@JsonSerializable()
class Missing5 {
  const Missing5({required this.key, required this.label});

  factory Missing5.fromJson(Map<String, Object?> json) =>
      _$Missing5FromJson(json);

  final AgentPlaceMissing key;
  final String label;

  Map<String, Object?> toJson() => _$Missing5ToJson(this);
}
