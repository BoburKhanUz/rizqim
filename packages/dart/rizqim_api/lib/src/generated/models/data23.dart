// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift2.dart';

part 'data23.g.dart';

@JsonSerializable()
class Data23 {
  const Data23({required this.shift});

  factory Data23.fromJson(Map<String, Object?> json) => _$Data23FromJson(json);

  final Shift2 shift;

  Map<String, Object?> toJson() => _$Data23ToJson(this);
}
