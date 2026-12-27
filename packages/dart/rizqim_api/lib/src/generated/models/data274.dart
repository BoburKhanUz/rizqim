// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count8.dart';

part 'data274.g.dart';

@JsonSerializable()
class Data274 {
  const Data274({required this.count});

  factory Data274.fromJson(Map<String, Object?> json) =>
      _$Data274FromJson(json);

  final Count8 count;

  Map<String, Object?> toJson() => _$Data274ToJson(this);
}
