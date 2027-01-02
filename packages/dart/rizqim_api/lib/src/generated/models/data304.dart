// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'story_state.dart';
import 'story_mode.dart';
import 'story_direction.dart';
import 'reasons.dart';

part 'data304.g.dart';

@JsonSerializable()
class Data304 {
  const Data304({
    required this.date,
    required this.state,
    required this.holiday,
    required this.mode,
    required this.value,
    required this.coveragePercent,
    required this.comparedValue,
    required this.refunded,
    required this.baseDate,
    required this.baseValue,
    required this.difference,
    required this.direction,
    required this.reasons,
    required this.other,
  });

  factory Data304.fromJson(Map<String, Object?> json) =>
      _$Data304FromJson(json);

  final String date;
  final StoryState state;
  final bool holiday;
  final StoryMode mode;
  final String? value;
  @JsonKey(name: 'coverage_percent')
  final String? coveragePercent;
  @JsonKey(name: 'compared_value')
  final String? comparedValue;
  final String? refunded;
  @JsonKey(name: 'base_date')
  final String? baseDate;
  @JsonKey(name: 'base_value')
  final String? baseValue;
  final String? difference;
  final StoryDirection direction;
  final List<Reasons> reasons;
  final String? other;

  Map<String, Object?> toJson() => _$Data304ToJson(this);
}
