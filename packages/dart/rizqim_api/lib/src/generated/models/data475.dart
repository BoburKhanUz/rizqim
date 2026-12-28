// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift6.dart';
import 'report.dart';
import 'shifts5.dart';

part 'data475.g.dart';

@JsonSerializable()
class Data475 {
  const Data475({
    required this.shift,
    required this.report,
    required this.shifts,
  });

  factory Data475.fromJson(Map<String, Object?> json) =>
      _$Data475FromJson(json);

  final Shift6? shift;
  final Report? report;
  final List<Shifts5> shifts;

  Map<String, Object?> toJson() => _$Data475ToJson(this);
}
