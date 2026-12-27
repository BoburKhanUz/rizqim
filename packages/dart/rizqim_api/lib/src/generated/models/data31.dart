// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'preferences.dart';

part 'data31.g.dart';

@JsonSerializable()
class Data31 {
  const Data31({required this.preferences});

  factory Data31.fromJson(Map<String, Object?> json) => _$Data31FromJson(json);

  final List<Preferences> preferences;

  Map<String, Object?> toJson() => _$Data31ToJson(this);
}
