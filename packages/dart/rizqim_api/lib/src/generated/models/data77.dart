// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'preferences2.dart';

part 'data77.g.dart';

@JsonSerializable()
class Data77 {
  const Data77({required this.preferences});

  factory Data77.fromJson(Map<String, Object?> json) => _$Data77FromJson(json);

  final List<Preferences2> preferences;

  Map<String, Object?> toJson() => _$Data77ToJson(this);
}
