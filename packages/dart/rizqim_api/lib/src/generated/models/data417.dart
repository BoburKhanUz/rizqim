// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift2.dart';
import 'report.dart';
import 'shifts5.dart';

part 'data417.g.dart';

@JsonSerializable()
class Data417 {
  const Data417({
    required this.shift,
    required this.report,
    required this.shifts,
  });

  factory Data417.fromJson(Map<String, Object?> json) =>
      _$Data417FromJson(json);

  final Shift2? shift;
  final Report? report;
  final List<Shifts5> shifts;

  Map<String, Object?> toJson() => _$Data417ToJson(this);
}
