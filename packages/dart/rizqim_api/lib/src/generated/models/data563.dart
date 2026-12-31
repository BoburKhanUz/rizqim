// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data563.g.dart';

@JsonSerializable()
class Data563 {
  const Data563({required this.key, required this.kid});

  factory Data563.fromJson(Map<String, Object?> json) =>
      _$Data563FromJson(json);

  final String key;
  final int kid;

  Map<String, Object?> toJson() => _$Data563ToJson(this);
}
