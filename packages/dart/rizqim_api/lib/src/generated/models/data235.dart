// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings5.dart';

part 'data235.g.dart';

@JsonSerializable()
class Data235 {
  const Data235({required this.channels, required this.settings});

  factory Data235.fromJson(Map<String, Object?> json) =>
      _$Data235FromJson(json);

  final List<dynamic> channels;
  final List<Settings5> settings;

  Map<String, Object?> toJson() => _$Data235ToJson(this);
}
