// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data545.g.dart';

@JsonSerializable()
class Data545 {
  const Data545({required this.key, required this.kid});

  factory Data545.fromJson(Map<String, Object?> json) =>
      _$Data545FromJson(json);

  final String key;
  final int kid;

  Map<String, Object?> toJson() => _$Data545ToJson(this);
}
