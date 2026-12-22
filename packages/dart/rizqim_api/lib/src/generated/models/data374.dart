// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'movement.dart';
import 'shift4.dart';

part 'data374.g.dart';

@JsonSerializable()
class Data374 {
  const Data374({required this.movement, required this.shift});

  factory Data374.fromJson(Map<String, Object?> json) =>
      _$Data374FromJson(json);

  final Movement movement;
  final Shift4 shift;

  Map<String, Object?> toJson() => _$Data374ToJson(this);
}
