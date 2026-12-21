// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'series2.g.dart';

@JsonSerializable()
class Series2 {
  const Series2({
    required this.date,
    required this.count,
    required this.average,
  });

  factory Series2.fromJson(Map<String, Object?> json) =>
      _$Series2FromJson(json);

  final String date;
  final int count;
  final String average;

  Map<String, Object?> toJson() => _$Series2ToJson(this);
}
