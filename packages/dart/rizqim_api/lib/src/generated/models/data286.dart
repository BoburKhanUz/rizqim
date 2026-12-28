// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings6.dart';

part 'data286.g.dart';

@JsonSerializable()
class Data286 {
  const Data286({required this.channels, required this.settings});

  factory Data286.fromJson(Map<String, Object?> json) =>
      _$Data286FromJson(json);

  final List<dynamic> channels;
  final List<Settings6> settings;

  Map<String, Object?> toJson() => _$Data286ToJson(this);
}
