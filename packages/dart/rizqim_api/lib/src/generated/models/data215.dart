// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings3.dart';
import 'options6.dart';

part 'data215.g.dart';

@JsonSerializable()
class Data215 {
  const Data215({required this.settings, required this.options});

  factory Data215.fromJson(Map<String, Object?> json) =>
      _$Data215FromJson(json);

  final Settings3 settings;
  final Options6 options;

  Map<String, Object?> toJson() => _$Data215ToJson(this);
}
