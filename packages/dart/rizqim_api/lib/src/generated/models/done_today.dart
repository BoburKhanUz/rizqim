// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_place_event_kind.dart';

part 'done_today.g.dart';

@JsonSerializable()
class DoneToday {
  const DoneToday({
    required this.uuid,
    required this.name,
    required this.kind,
    required this.label,
    required this.at,
  });

  factory DoneToday.fromJson(Map<String, Object?> json) =>
      _$DoneTodayFromJson(json);

  final String uuid;
  final String name;
  final AgentPlaceEventKind kind;
  final String label;
  final String at;

  Map<String, Object?> toJson() => _$DoneTodayToJson(this);
}
