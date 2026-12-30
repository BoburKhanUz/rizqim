// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift12.dart';
import 'report3.dart';

part 'data514.g.dart';

@JsonSerializable()
class Data514 {
  const Data514({required this.shift, required this.report});

  factory Data514.fromJson(Map<String, Object?> json) =>
      _$Data514FromJson(json);

  final Shift12 shift;
  final Report3 report;

  Map<String, Object?> toJson() => _$Data514ToJson(this);
}
