// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'errors.dart';
import 'meta3.dart';

part 'data358.g.dart';

@JsonSerializable()
class Data358 {
  const Data358({required this.errors, required this.meta});

  factory Data358.fromJson(Map<String, Object?> json) =>
      _$Data358FromJson(json);

  final List<Errors> errors;
  final Meta3 meta;

  Map<String, Object?> toJson() => _$Data358ToJson(this);
}
