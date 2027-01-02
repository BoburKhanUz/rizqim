// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings5.dart';
import 'options6.dart';

part 'data298.g.dart';

@JsonSerializable()
class Data298 {
  const Data298({required this.settings, required this.options});

  factory Data298.fromJson(Map<String, Object?> json) =>
      _$Data298FromJson(json);

  final Settings5 settings;
  final Options6 options;

  Map<String, Object?> toJson() => _$Data298ToJson(this);
}
