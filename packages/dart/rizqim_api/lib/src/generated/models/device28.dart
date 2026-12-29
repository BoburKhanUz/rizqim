// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'device28.g.dart';

@JsonSerializable()
class Device28 {
  const Device28({required this.uuid, required this.name});

  factory Device28.fromJson(Map<String, Object?> json) =>
      _$Device28FromJson(json);

  final String uuid;
  final String? name;

  Map<String, Object?> toJson() => _$Device28ToJson(this);
}
