// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'campaign.dart';
import 'period3.dart';
import 'totals.dart';
import 'series.dart';

part 'data185.g.dart';

@JsonSerializable()
class Data185 {
  const Data185({
    required this.campaign,
    required this.period,
    required this.collecting,
    required this.totals,
    required this.series,
  });

  factory Data185.fromJson(Map<String, Object?> json) =>
      _$Data185FromJson(json);

  final Campaign campaign;
  final Period3 period;
  final bool collecting;
  final Totals totals;
  final List<Series> series;

  Map<String, Object?> toJson() => _$Data185ToJson(this);
}
