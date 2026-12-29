// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift3.dart';
import 'ingest2.dart';
import 'gps2.dart';

part 'data23.g.dart';

@JsonSerializable()
class Data23 {
  const Data23({required this.shift, required this.ingest, required this.gps});

  factory Data23.fromJson(Map<String, Object?> json) => _$Data23FromJson(json);

  final Shift3 shift;
  final Ingest2? ingest;
  final Gps2? gps;

  Map<String, Object?> toJson() => _$Data23ToJson(this);
}
