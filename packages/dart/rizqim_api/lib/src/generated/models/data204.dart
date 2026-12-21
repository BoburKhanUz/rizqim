// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings5.dart';

part 'data204.g.dart';

@JsonSerializable()
class Data204 {
  const Data204({required this.channels, required this.settings});

  factory Data204.fromJson(Map<String, Object?> json) =>
      _$Data204FromJson(json);

  final List<dynamic> channels;
  final List<Settings5> settings;

  Map<String, Object?> toJson() => _$Data204ToJson(this);
}
