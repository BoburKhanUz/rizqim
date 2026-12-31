// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'box9.g.dart';

@JsonSerializable()
class Box9 {
  const Box9({
    required this.x,
    required this.y,
    required this.w,
    required this.h,
  });

  factory Box9.fromJson(Map<String, Object?> json) => _$Box9FromJson(json);

  final num x;
  final num y;
  final num w;
  final num h;

  Map<String, Object?> toJson() => _$Box9ToJson(this);
}
