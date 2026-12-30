// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings5.dart';
import 'options7.dart';

part 'data263.g.dart';

@JsonSerializable()
class Data263 {
  const Data263({required this.settings, required this.options});

  factory Data263.fromJson(Map<String, Object?> json) =>
      _$Data263FromJson(json);

  final Settings5 settings;
  final Options7 options;

  Map<String, Object?> toJson() => _$Data263ToJson(this);
}
