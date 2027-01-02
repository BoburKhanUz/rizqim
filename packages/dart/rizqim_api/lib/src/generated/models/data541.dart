// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift9.dart';
import 'report.dart';
import 'shifts5.dart';
import 'last_close.dart';

part 'data541.g.dart';

@JsonSerializable()
class Data541 {
  const Data541({
    required this.shift,
    required this.report,
    required this.shifts,
    required this.lastClose,
  });

  factory Data541.fromJson(Map<String, Object?> json) =>
      _$Data541FromJson(json);

  final Shift9? shift;
  final Report? report;
  final List<Shifts5> shifts;
  @JsonKey(name: 'last_close')
  final LastClose? lastClose;

  Map<String, Object?> toJson() => _$Data541ToJson(this);
}
