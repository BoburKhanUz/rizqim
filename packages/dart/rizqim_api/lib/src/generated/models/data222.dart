// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period7.dart';
import 'steps.dart';
import 'weeks.dart';

part 'data222.g.dart';

@JsonSerializable()
class Data222 {
  const Data222({
    required this.period,
    required this.collecting,
    required this.dataSince,
    required this.minGroup,
    required this.suppressedWeeks,
    required this.steps,
    required this.weeks,
  });

  factory Data222.fromJson(Map<String, Object?> json) =>
      _$Data222FromJson(json);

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

  Map<String, Object?> toJson() => _$Data222ToJson(this);
}
