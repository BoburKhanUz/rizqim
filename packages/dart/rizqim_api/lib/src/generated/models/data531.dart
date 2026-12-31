// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'errors.dart';
import 'meta8.dart';

part 'data531.g.dart';

@JsonSerializable()
class Data531 {
  const Data531({required this.errors, required this.meta});

  factory Data531.fromJson(Map<String, Object?> json) =>
      _$Data531FromJson(json);

  final List<Errors> errors;
  final Meta8 meta;

  Map<String, Object?> toJson() => _$Data531ToJson(this);
}
