// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift2.dart';
import 'report.dart';
import 'shifts5.dart';

part 'data389.g.dart';

@JsonSerializable()
class Data389 {
  const Data389({
    required this.shift,
    required this.report,
    required this.shifts,
  });

  factory Data389.fromJson(Map<String, Object?> json) =>
      _$Data389FromJson(json);

  final Shift2? shift;
  final Report? report;
  final List<Shifts5> shifts;

  Map<String, Object?> toJson() => _$Data389ToJson(this);
}
