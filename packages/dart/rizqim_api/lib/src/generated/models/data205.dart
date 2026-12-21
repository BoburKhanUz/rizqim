// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings5.dart';

part 'data205.g.dart';

@JsonSerializable()
class Data205 {
  const Data205({required this.channels, required this.settings});

  factory Data205.fromJson(Map<String, Object?> json) =>
      _$Data205FromJson(json);

  final List<dynamic> channels;
  final List<Settings5> settings;

  Map<String, Object?> toJson() => _$Data205ToJson(this);
}
