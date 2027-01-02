// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_event_kind.dart';

part 'events9.g.dart';

@JsonSerializable()
class Events9 {
  const Events9({required this.kind, required this.label, required this.at});

  factory Events9.fromJson(Map<String, Object?> json) =>
      _$Events9FromJson(json);

  final AgentPlaceEventKind kind;
  final String label;
  final String at;

  Map<String, Object?> toJson() => _$Events9ToJson(this);
}
