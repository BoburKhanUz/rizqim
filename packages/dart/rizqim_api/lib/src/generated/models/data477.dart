// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift6.dart';
import 'report.dart';
import 'shifts5.dart';

part 'data477.g.dart';

@JsonSerializable()
class Data477 {
  const Data477({
    required this.shift,
    required this.report,
    required this.shifts,
  });

  factory Data477.fromJson(Map<String, Object?> json) =>
      _$Data477FromJson(json);

  final Shift6? shift;
  final Report? report;
  final List<Shifts5> shifts;

  Map<String, Object?> toJson() => _$Data477ToJson(this);
}
