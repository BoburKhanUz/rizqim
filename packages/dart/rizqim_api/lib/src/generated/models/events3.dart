// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_event_kind.dart';

part 'events3.g.dart';

@JsonSerializable()
class Events3 {
  const Events3({required this.kind, required this.label, required this.at});

  factory Events3.fromJson(Map<String, Object?> json) =>
      _$Events3FromJson(json);

  final AgentPlaceEventKind kind;
  final String label;
  final String at;

  Map<String, Object?> toJson() => _$Events3ToJson(this);
}
