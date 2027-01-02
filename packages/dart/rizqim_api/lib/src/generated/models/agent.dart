// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'agent.g.dart';

@JsonSerializable()
class Agent {
  const Agent({required this.id, required this.name, required this.area});

  factory Agent.fromJson(Map<String, Object?> json) => _$AgentFromJson(json);

  final int id;
  final String name;
  final String area;

  Map<String, Object?> toJson() => _$AgentToJson(this);
}
