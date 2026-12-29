// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data56.g.dart';

@JsonSerializable()
class Data56 {
  const Data56({required this.features});

  factory Data56.fromJson(Map<String, Object?> json) => _$Data56FromJson(json);

  final Map<String, bool> features;

  Map<String, Object?> toJson() => _$Data56ToJson(this);
}
