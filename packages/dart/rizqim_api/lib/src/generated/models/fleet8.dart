// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'state4.dart';

part 'fleet8.g.dart';

@JsonSerializable()
class Fleet8 {
  const Fleet8({required this.state, required this.text});

  factory Fleet8.fromJson(Map<String, Object?> json) => _$Fleet8FromJson(json);

  final State4 state;
  final String text;

  Map<String, Object?> toJson() => _$Fleet8ToJson(this);
}
