// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'errors.dart';
import 'meta8.dart';

part 'data436.g.dart';

@JsonSerializable()
class Data436 {
  const Data436({required this.errors, required this.meta});

  factory Data436.fromJson(Map<String, Object?> json) =>
      _$Data436FromJson(json);

  final List<Errors> errors;
  final Meta8 meta;

  Map<String, Object?> toJson() => _$Data436ToJson(this);
}
