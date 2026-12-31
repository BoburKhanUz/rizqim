// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period7.dart';
import 'steps.dart';
import 'weeks.dart';

part 'data305.g.dart';

@JsonSerializable()
class Data305 {
  const Data305({
    required this.period,
    required this.collecting,
    required this.dataSince,
    required this.minGroup,
    required this.suppressedWeeks,
    required this.steps,
    required this.weeks,
  });

  factory Data305.fromJson(Map<String, Object?> json) =>
      _$Data305FromJson(json);

  final Period7 period;
  final bool collecting;
  @JsonKey(name: 'data_since')
  final String? dataSince;
  @JsonKey(name: 'min_group')
  final int minGroup;
  @JsonKey(name: 'suppressed_weeks')
  final int suppressedWeeks;
  final List<Steps> steps;
  final List<Weeks> weeks;

  Map<String, Object?> toJson() => _$Data305ToJson(this);
}
