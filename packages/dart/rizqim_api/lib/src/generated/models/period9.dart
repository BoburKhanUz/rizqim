// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period9.g.dart';

@JsonSerializable()
class Period9 {
  const Period9({
    required this.from,
    required this.to,
    required this.weeks,
    required this.timezone,
  });

  factory Period9.fromJson(Map<String, Object?> json) =>
      _$Period9FromJson(json);

  final String from;
  final String to;
  final int weeks;
  final String timezone;

  Map<String, Object?> toJson() => _$Period9ToJson(this);
}
