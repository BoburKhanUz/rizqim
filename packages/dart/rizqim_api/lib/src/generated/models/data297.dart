// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data297.g.dart';

@JsonSerializable()
class Data297 {
  const Data297({required this.path, required this.url});

  factory Data297.fromJson(Map<String, Object?> json) =>
      _$Data297FromJson(json);

  final String path;
  final String url;

  Map<String, Object?> toJson() => _$Data297ToJson(this);
}
