// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data387.g.dart';

@JsonSerializable()
class Data387 {
  const Data387({required this.key, required this.kid});

  factory Data387.fromJson(Map<String, Object?> json) =>
      _$Data387FromJson(json);

  final String key;
  final int kid;

  Map<String, Object?> toJson() => _$Data387ToJson(this);
}
