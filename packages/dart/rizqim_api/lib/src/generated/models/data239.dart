// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings4.dart';
import 'options6.dart';

part 'data239.g.dart';

@JsonSerializable()
class Data239 {
  const Data239({required this.settings, required this.options});

  factory Data239.fromJson(Map<String, Object?> json) =>
      _$Data239FromJson(json);

  final Settings4 settings;
  final Options6 options;

  Map<String, Object?> toJson() => _$Data239ToJson(this);
}
