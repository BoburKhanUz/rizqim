// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period9.dart';
import 'products9.dart';

part 'data307.g.dart';

@JsonSerializable()
class Data307 {
  const Data307({
    required this.period,
    required this.collecting,
    required this.dataSince,
    required this.minGroup,
    required this.suppressedWeeks,
    required this.products,
  });

  factory Data307.fromJson(Map<String, Object?> json) =>
      _$Data307FromJson(json);

  final Period9 period;
  final bool collecting;
  @JsonKey(name: 'data_since')
  final String? dataSince;
  @JsonKey(name: 'min_group')
  final int minGroup;
  @JsonKey(name: 'suppressed_weeks')
  final int suppressedWeeks;
  final List<Products9> products;

  Map<String, Object?> toJson() => _$Data307ToJson(this);
}
