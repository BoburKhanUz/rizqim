// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'movement.dart';
import 'shift11.dart';

part 'data525.g.dart';

@JsonSerializable()
class Data525 {
  const Data525({required this.movement, required this.shift});

  factory Data525.fromJson(Map<String, Object?> json) =>
      _$Data525FromJson(json);

  final Movement movement;
  final Shift11 shift;

  Map<String, Object?> toJson() => _$Data525ToJson(this);
}
