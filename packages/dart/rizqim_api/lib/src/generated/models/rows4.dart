// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows4.g.dart';

@JsonSerializable()
class Rows4 {
  const Rows4({required this.weekday, required this.hours});

  factory Rows4.fromJson(Map<String, Object?> json) => _$Rows4FromJson(json);

  final int weekday;
  final List<int> hours;

  Map<String, Object?> toJson() => _$Rows4ToJson(this);
}
