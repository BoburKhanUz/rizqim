// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_event_kind.dart';

part 'events5.g.dart';

@JsonSerializable()
class Events5 {
  const Events5({required this.kind, required this.label, required this.at});

  factory Events5.fromJson(Map<String, Object?> json) =>
      _$Events5FromJson(json);

  final AgentPlaceEventKind kind;
  final String label;
  final String at;

  Map<String, Object?> toJson() => _$Events5ToJson(this);
}
