// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'rows8.dart';

part 'hours3.g.dart';

@JsonSerializable()
class Hours3 {
  const Hours3({
    required this.timezone,
    required this.basis,
    required this.rows,
  });

  factory Hours3.fromJson(Map<String, Object?> json) => _$Hours3FromJson(json);

  final String timezone;
  final String basis;
  final List<Rows8> rows;

  Map<String, Object?> toJson() => _$Hours3ToJson(this);
}
