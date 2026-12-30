// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'movement.dart';
import 'shift8.dart';

part 'data497.g.dart';

@JsonSerializable()
class Data497 {
  const Data497({required this.movement, required this.shift});

  factory Data497.fromJson(Map<String, Object?> json) =>
      _$Data497FromJson(json);

  final Movement movement;
  final Shift8 shift;

  Map<String, Object?> toJson() => _$Data497ToJson(this);
}
