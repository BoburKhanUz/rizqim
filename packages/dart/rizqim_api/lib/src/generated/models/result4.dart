// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'result4.g.dart';

@JsonSerializable()
class Result4 {
  const Result4({required this.created, required this.repriced});

  factory Result4.fromJson(Map<String, Object?> json) =>
      _$Result4FromJson(json);

  final int created;
  final int repriced;

  Map<String, Object?> toJson() => _$Result4ToJson(this);
}
