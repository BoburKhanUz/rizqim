// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data535.g.dart';

@JsonSerializable()
class Data535 {
  const Data535({required this.key, required this.kid});

  factory Data535.fromJson(Map<String, Object?> json) =>
      _$Data535FromJson(json);

  final String key;
  final int kid;

  Map<String, Object?> toJson() => _$Data535ToJson(this);
}
