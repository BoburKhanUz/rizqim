// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift6.dart';
import 'report.dart';
import 'shifts5.dart';
import 'last_close.dart';

part 'data487.g.dart';

@JsonSerializable()
class Data487 {
  const Data487({
    required this.shift,
    required this.report,
    required this.shifts,
    required this.lastClose,
  });

  factory Data487.fromJson(Map<String, Object?> json) =>
      _$Data487FromJson(json);

  final Shift6? shift;
  final Report? report;
  final List<Shifts5> shifts;
  @JsonKey(name: 'last_close')
  final LastClose? lastClose;

  Map<String, Object?> toJson() => _$Data487ToJson(this);
}
