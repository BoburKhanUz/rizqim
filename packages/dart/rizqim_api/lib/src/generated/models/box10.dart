// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'box10.g.dart';

@JsonSerializable()
class Box10 {
  const Box10({
    required this.x,
    required this.y,
    required this.w,
    required this.h,
  });

  factory Box10.fromJson(Map<String, Object?> json) => _$Box10FromJson(json);

  final num x;
  final num y;
  final num w;
  final num h;

  Map<String, Object?> toJson() => _$Box10ToJson(this);
}
