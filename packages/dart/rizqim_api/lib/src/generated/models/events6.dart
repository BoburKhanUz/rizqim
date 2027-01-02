// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_event_kind.dart';

part 'events6.g.dart';

@JsonSerializable()
class Events6 {
  const Events6({required this.kind, required this.label, required this.at});

  factory Events6.fromJson(Map<String, Object?> json) =>
      _$Events6FromJson(json);

  final AgentPlaceEventKind kind;
  final String label;
  final String at;

  Map<String, Object?> toJson() => _$Events6ToJson(this);
}
