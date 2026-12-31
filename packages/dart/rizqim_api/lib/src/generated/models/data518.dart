// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'movement.dart';
import 'shift11.dart';

part 'data518.g.dart';

@JsonSerializable()
class Data518 {
  const Data518({required this.movement, required this.shift});

  factory Data518.fromJson(Map<String, Object?> json) =>
      _$Data518FromJson(json);

  final Movement movement;
  final Shift11 shift;

  Map<String, Object?> toJson() => _$Data518ToJson(this);
}
