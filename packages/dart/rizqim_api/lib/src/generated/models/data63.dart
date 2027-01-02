// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift4.dart';

part 'data63.g.dart';

@JsonSerializable()
class Data63 {
  const Data63({required this.shift});

  factory Data63.fromJson(Map<String, Object?> json) => _$Data63FromJson(json);

  final Shift4 shift;

  Map<String, Object?> toJson() => _$Data63ToJson(this);
}
