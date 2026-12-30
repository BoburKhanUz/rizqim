// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings5.dart';
import 'options7.dart';

part 'data260.g.dart';

@JsonSerializable()
class Data260 {
  const Data260({required this.settings, required this.options});

  factory Data260.fromJson(Map<String, Object?> json) =>
      _$Data260FromJson(json);

  final Settings5 settings;
  final Options7 options;

  Map<String, Object?> toJson() => _$Data260ToJson(this);
}
