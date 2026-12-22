// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows7.g.dart';

@JsonSerializable()
class Rows7 {
  const Rows7({required this.weekday, required this.hours});

  factory Rows7.fromJson(Map<String, Object?> json) => _$Rows7FromJson(json);

  final int weekday;
  final List<int> hours;

  Map<String, Object?> toJson() => _$Rows7ToJson(this);
}
