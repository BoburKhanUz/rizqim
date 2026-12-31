// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'movement.dart';
import 'shift11.dart';

part 'data511.g.dart';

@JsonSerializable()
class Data511 {
  const Data511({required this.movement, required this.shift});

  factory Data511.fromJson(Map<String, Object?> json) =>
      _$Data511FromJson(json);

  final Movement movement;
  final Shift11 shift;

  Map<String, Object?> toJson() => _$Data511ToJson(this);
}
