// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift6.dart';
import 'report.dart';
import 'shifts5.dart';

part 'data454.g.dart';

@JsonSerializable()
class Data454 {
  const Data454({
    required this.shift,
    required this.report,
    required this.shifts,
  });

  factory Data454.fromJson(Map<String, Object?> json) =>
      _$Data454FromJson(json);

  final Shift6? shift;
  final Report? report;
  final List<Shifts5> shifts;

  Map<String, Object?> toJson() => _$Data454ToJson(this);
}
