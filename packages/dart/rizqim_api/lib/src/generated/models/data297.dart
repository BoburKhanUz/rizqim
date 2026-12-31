// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'story_mode.dart';
import 'story_direction.dart';
import 'reasons.dart';

part 'data297.g.dart';

@JsonSerializable()
class Data297 {
  const Data297({
    required this.date,
    required this.finished,
    required this.hasSales,
    required this.mode,
    required this.value,
    required this.baseDate,
    required this.baseValue,
    required this.difference,
    required this.direction,
    required this.reasons,
    required this.other,
  });

  factory Data297.fromJson(Map<String, Object?> json) =>
      _$Data297FromJson(json);

  final String date;
  final bool finished;
  @JsonKey(name: 'has_sales')
  final bool hasSales;
  final StoryMode mode;
  final String? value;
  @JsonKey(name: 'base_date')
  final String? baseDate;
  @JsonKey(name: 'base_value')
  final String? baseValue;
  final String? difference;
  final StoryDirection direction;
  final List<Reasons> reasons;
  final String? other;

  Map<String, Object?> toJson() => _$Data297ToJson(this);
}
