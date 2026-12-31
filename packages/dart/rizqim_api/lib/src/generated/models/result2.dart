// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'result2.g.dart';

@JsonSerializable()
class Result2 {
  const Result2({required this.created, required this.repriced});

  factory Result2.fromJson(Map<String, Object?> json) =>
      _$Result2FromJson(json);

  final int created;
  final int repriced;

  Map<String, Object?> toJson() => _$Result2ToJson(this);
}
