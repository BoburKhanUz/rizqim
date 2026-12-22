// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift5.dart';
import 'report3.dart';

part 'data394.g.dart';

@JsonSerializable()
class Data394 {
  const Data394({required this.shift, required this.report});

  factory Data394.fromJson(Map<String, Object?> json) =>
      _$Data394FromJson(json);

  final Shift5 shift;
  final Report3 report;

  Map<String, Object?> toJson() => _$Data394ToJson(this);
}
