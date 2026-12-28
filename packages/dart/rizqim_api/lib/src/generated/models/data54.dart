// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'preferences2.dart';

part 'data54.g.dart';

@JsonSerializable()
class Data54 {
  const Data54({required this.preferences});

  factory Data54.fromJson(Map<String, Object?> json) => _$Data54FromJson(json);

  final List<Preferences2> preferences;

  Map<String, Object?> toJson() => _$Data54ToJson(this);
}
