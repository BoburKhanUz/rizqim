// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'errors.dart';
import 'meta8.dart';

part 'data499.g.dart';

@JsonSerializable()
class Data499 {
  const Data499({required this.errors, required this.meta});

  factory Data499.fromJson(Map<String, Object?> json) =>
      _$Data499FromJson(json);

  final List<Errors> errors;
  final Meta8 meta;

  Map<String, Object?> toJson() => _$Data499ToJson(this);
}
