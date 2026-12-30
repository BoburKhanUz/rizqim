// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings7.dart';

part 'data309.g.dart';

@JsonSerializable()
class Data309 {
  const Data309({required this.channels, required this.settings});

  factory Data309.fromJson(Map<String, Object?> json) =>
      _$Data309FromJson(json);

  final List<dynamic> channels;
  final List<Settings7> settings;

  Map<String, Object?> toJson() => _$Data309ToJson(this);
}
