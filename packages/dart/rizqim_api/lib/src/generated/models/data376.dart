// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'errors.dart';
import 'meta3.dart';

part 'data376.g.dart';

@JsonSerializable()
class Data376 {
  const Data376({required this.errors, required this.meta});

  factory Data376.fromJson(Map<String, Object?> json) =>
      _$Data376FromJson(json);

  final List<Errors> errors;
  final Meta3 meta;

  Map<String, Object?> toJson() => _$Data376ToJson(this);
}
