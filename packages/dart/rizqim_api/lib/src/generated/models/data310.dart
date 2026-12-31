// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings7.dart';

part 'data310.g.dart';

@JsonSerializable()
class Data310 {
  const Data310({required this.channels, required this.settings});

  factory Data310.fromJson(Map<String, Object?> json) =>
      _$Data310FromJson(json);

  final List<dynamic> channels;
  final List<Settings7> settings;

  Map<String, Object?> toJson() => _$Data310ToJson(this);
}
