// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'device27.g.dart';

@JsonSerializable()
class Device27 {
  const Device27({required this.uuid, required this.name});

  factory Device27.fromJson(Map<String, Object?> json) =>
      _$Device27FromJson(json);

  final String uuid;
  final String? name;

  Map<String, Object?> toJson() => _$Device27ToJson(this);
}
