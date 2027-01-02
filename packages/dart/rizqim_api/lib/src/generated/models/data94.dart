// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'preferences.dart';

part 'data94.g.dart';

@JsonSerializable()
class Data94 {
  const Data94({required this.preferences});

  factory Data94.fromJson(Map<String, Object?> json) => _$Data94FromJson(json);

  final List<Preferences> preferences;

  Map<String, Object?> toJson() => _$Data94ToJson(this);
}
