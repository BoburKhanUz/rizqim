// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'meta10.g.dart';

@JsonSerializable()
class Meta10 {
  const Meta10({required this.nextCursor, required this.perPage});

  factory Meta10.fromJson(Map<String, Object?> json) => _$Meta10FromJson(json);

  @JsonKey(name: 'next_cursor')
  final String? nextCursor;
  @JsonKey(name: 'per_page')
  final int perPage;

  Map<String, Object?> toJson() => _$Meta10ToJson(this);
}
