// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift4.dart';

part 'data34.g.dart';

@JsonSerializable()
class Data34 {
  const Data34({required this.shift});

  factory Data34.fromJson(Map<String, Object?> json) => _$Data34FromJson(json);

  final Shift4 shift;

  Map<String, Object?> toJson() => _$Data34ToJson(this);
}
