// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_missing.dart';

part 'missing.g.dart';

@JsonSerializable()
class Missing {
  const Missing({required this.key, required this.label});

  factory Missing.fromJson(Map<String, Object?> json) =>
      _$MissingFromJson(json);

  final AgentPlaceMissing key;
  final String label;

  Map<String, Object?> toJson() => _$MissingToJson(this);
}
