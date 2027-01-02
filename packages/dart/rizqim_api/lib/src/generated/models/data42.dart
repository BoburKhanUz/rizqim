// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift2.dart';

part 'data42.g.dart';

@JsonSerializable()
class Data42 {
  const Data42({required this.shift});

  factory Data42.fromJson(Map<String, Object?> json) => _$Data42FromJson(json);

  final Shift2 shift;

  Map<String, Object?> toJson() => _$Data42ToJson(this);
}
