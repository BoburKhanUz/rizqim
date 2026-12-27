// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data488.g.dart';

@JsonSerializable()
class Data488 {
  const Data488({required this.key, required this.kid});

  factory Data488.fromJson(Map<String, Object?> json) =>
      _$Data488FromJson(json);

  final String key;
  final int kid;

  Map<String, Object?> toJson() => _$Data488ToJson(this);
}
