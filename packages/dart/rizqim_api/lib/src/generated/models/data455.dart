// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift9.dart';
import 'report3.dart';

part 'data455.g.dart';

@JsonSerializable()
class Data455 {
  const Data455({required this.shift, required this.report});

  factory Data455.fromJson(Map<String, Object?> json) =>
      _$Data455FromJson(json);

  final Shift9 shift;
  final Report3 report;

  Map<String, Object?> toJson() => _$Data455ToJson(this);
}
