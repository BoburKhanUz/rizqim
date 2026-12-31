// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'box3.g.dart';

@JsonSerializable()
class Box3 {
  const Box3({
    required this.x,
    required this.y,
    required this.w,
    required this.h,
  });

  factory Box3.fromJson(Map<String, Object?> json) => _$Box3FromJson(json);

  final num x;
  final num y;
  final num w;
  final num h;

  Map<String, Object?> toJson() => _$Box3ToJson(this);
}
