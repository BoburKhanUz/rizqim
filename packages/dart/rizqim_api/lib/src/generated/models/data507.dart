// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'errors.dart';
import 'meta8.dart';

part 'data507.g.dart';

@JsonSerializable()
class Data507 {
  const Data507({required this.errors, required this.meta});

  factory Data507.fromJson(Map<String, Object?> json) =>
      _$Data507FromJson(json);

  final List<Errors> errors;
  final Meta8 meta;

  Map<String, Object?> toJson() => _$Data507ToJson(this);
}
