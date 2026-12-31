// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data552.g.dart';

@JsonSerializable()
class Data552 {
  const Data552({required this.rating, required this.reviewCount});

  factory Data552.fromJson(Map<String, Object?> json) =>
      _$Data552FromJson(json);

  final String rating;
  @JsonKey(name: 'review_count')
  final int reviewCount;

  Map<String, Object?> toJson() => _$Data552ToJson(this);
}
