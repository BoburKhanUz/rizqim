// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift6.dart';

part 'data84.g.dart';

@JsonSerializable()
class Data84 {
  const Data84({required this.shift});

  factory Data84.fromJson(Map<String, Object?> json) => _$Data84FromJson(json);

  final Shift6 shift;

  Map<String, Object?> toJson() => _$Data84ToJson(this);
}
