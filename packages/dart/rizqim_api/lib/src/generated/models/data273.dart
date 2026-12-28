// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings6.dart';

part 'data273.g.dart';

@JsonSerializable()
class Data273 {
  const Data273({required this.channels, required this.settings});

  factory Data273.fromJson(Map<String, Object?> json) =>
      _$Data273FromJson(json);

  final List<dynamic> channels;
  final List<Settings6> settings;

  Map<String, Object?> toJson() => _$Data273ToJson(this);
}
