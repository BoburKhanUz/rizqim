// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings7.dart';

part 'data311.g.dart';

@JsonSerializable()
class Data311 {
  const Data311({required this.channels, required this.settings});

  factory Data311.fromJson(Map<String, Object?> json) =>
      _$Data311FromJson(json);

  final List<dynamic> channels;
  final List<Settings7> settings;

  Map<String, Object?> toJson() => _$Data311ToJson(this);
}
