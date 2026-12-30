// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift10.dart';
import 'report2.dart';

part 'shifts5.g.dart';

@JsonSerializable()
class Shifts5 {
  const Shifts5({required this.shift, required this.report});

  factory Shifts5.fromJson(Map<String, Object?> json) =>
      _$Shifts5FromJson(json);

  final Shift10 shift;
  final Report2 report;

  Map<String, Object?> toJson() => _$Shifts5ToJson(this);
}
