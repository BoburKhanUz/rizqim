// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'meta2.g.dart';

@JsonSerializable()
class Meta2 {
  const Meta2({required this.lowCount});

  factory Meta2.fromJson(Map<String, Object?> json) => _$Meta2FromJson(json);

  @JsonKey(name: 'low_count')
  final int lowCount;

  Map<String, Object?> toJson() => _$Meta2ToJson(this);
}
