// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data555.g.dart';

@JsonSerializable()
class Data555 {
  const Data555({required this.key, required this.kid});

  factory Data555.fromJson(Map<String, Object?> json) =>
      _$Data555FromJson(json);

  final String key;
  final int kid;

  Map<String, Object?> toJson() => _$Data555ToJson(this);
}
