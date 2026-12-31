// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count8.dart';

part 'data345.g.dart';

@JsonSerializable()
class Data345 {
  const Data345({required this.count});

  factory Data345.fromJson(Map<String, Object?> json) =>
      _$Data345FromJson(json);

  final Count8 count;

  Map<String, Object?> toJson() => _$Data345ToJson(this);
}
