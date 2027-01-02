// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'place.dart';
import 'agent_today_why.dart';

part 'go.g.dart';

@JsonSerializable()
class Go {
  const Go({required this.place, required this.why, required this.dueOn});

  factory Go.fromJson(Map<String, Object?> json) => _$GoFromJson(json);

  final Place place;
  final AgentTodayWhy why;
  @JsonKey(name: 'due_on')
  final String? dueOn;

  Map<String, Object?> toJson() => _$GoToJson(this);
}
