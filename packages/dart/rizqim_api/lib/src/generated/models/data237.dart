// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data237.g.dart';

@JsonSerializable()
class Data237 {
  const Data237({required this.hallId});

  factory Data237.fromJson(Map<String, Object?> json) =>
      _$Data237FromJson(json);

  @JsonKey(name: 'hall_id')
  final int hallId;

  Map<String, Object?> toJson() => _$Data237ToJson(this);
}
