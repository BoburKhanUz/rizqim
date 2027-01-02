// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift7.dart';

part 'data85.g.dart';

@JsonSerializable()
class Data85 {
  const Data85({required this.shift, required this.ingest, required this.gps});

  factory Data85.fromJson(Map<String, Object?> json) => _$Data85FromJson(json);

  final Shift7 shift;
  final dynamic ingest;
  final dynamic gps;

  Map<String, Object?> toJson() => _$Data85ToJson(this);
}
