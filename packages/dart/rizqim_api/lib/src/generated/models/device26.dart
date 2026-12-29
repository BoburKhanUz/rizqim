// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'device26.g.dart';

@JsonSerializable()
class Device26 {
  const Device26({required this.uuid, required this.name});

  factory Device26.fromJson(Map<String, Object?> json) =>
      _$Device26FromJson(json);

  final String uuid;
  final String? name;

  Map<String, Object?> toJson() => _$Device26ToJson(this);
}
