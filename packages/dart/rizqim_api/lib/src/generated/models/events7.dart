// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_event_kind.dart';

part 'events7.g.dart';

@JsonSerializable()
class Events7 {
  const Events7({required this.kind, required this.label, required this.at});

  factory Events7.fromJson(Map<String, Object?> json) =>
      _$Events7FromJson(json);

  final AgentPlaceEventKind kind;
  final String label;
  final String at;

  Map<String, Object?> toJson() => _$Events7ToJson(this);
}
