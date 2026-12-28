// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'movement.dart';
import 'shift8.dart';

part 'data457.g.dart';

@JsonSerializable()
class Data457 {
  const Data457({required this.movement, required this.shift});

  factory Data457.fromJson(Map<String, Object?> json) =>
      _$Data457FromJson(json);

  final Movement movement;
  final Shift8 shift;

  Map<String, Object?> toJson() => _$Data457ToJson(this);
}
