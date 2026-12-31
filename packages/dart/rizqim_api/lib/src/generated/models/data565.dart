// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data565.g.dart';

@JsonSerializable()
class Data565 {
  const Data565({required this.rating, required this.reviewCount});

  factory Data565.fromJson(Map<String, Object?> json) =>
      _$Data565FromJson(json);

  final String rating;
  @JsonKey(name: 'review_count')
  final int reviewCount;

  Map<String, Object?> toJson() => _$Data565ToJson(this);
}
