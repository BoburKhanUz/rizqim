// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'rows4.dart';

part 'heatmap.g.dart';

@JsonSerializable()
class Heatmap {
  const Heatmap({
    required this.timezone,
    required this.basis,
    required this.max,
    required this.total,
    required this.rows,
  });

  factory Heatmap.fromJson(Map<String, Object?> json) =>
      _$HeatmapFromJson(json);

  final String timezone;
  final String basis;
  final int max;
  final int total;
  final List<Rows4> rows;

  Map<String, Object?> toJson() => _$HeatmapToJson(this);
}
