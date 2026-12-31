// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings6.dart';
import 'options7.dart';

part 'data281.g.dart';

@JsonSerializable()
class Data281 {
  const Data281({required this.settings, required this.options});

  factory Data281.fromJson(Map<String, Object?> json) =>
      _$Data281FromJson(json);

  final Settings6 settings;
  final Options7 options;

  Map<String, Object?> toJson() => _$Data281ToJson(this);
}
