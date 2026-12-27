// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'campaign.dart';
import 'period3.dart';
import 'totals.dart';
import 'series.dart';

part 'data164.g.dart';

@JsonSerializable()
class Data164 {
  const Data164({
    required this.campaign,
    required this.period,
    required this.collecting,
    required this.totals,
    required this.series,
  });

  factory Data164.fromJson(Map<String, Object?> json) =>
      _$Data164FromJson(json);

  final Campaign campaign;
  final Period3 period;
  final bool collecting;
  final Totals totals;
  final List<Series> series;

  Map<String, Object?> toJson() => _$Data164ToJson(this);
}
