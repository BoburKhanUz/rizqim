// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'errors.dart';
import 'meta5.dart';

part 'data403.g.dart';

@JsonSerializable()
class Data403 {
  const Data403({required this.errors, required this.meta});

  factory Data403.fromJson(Map<String, Object?> json) =>
      _$Data403FromJson(json);

  final List<Errors> errors;
  final Meta5 meta;

  Map<String, Object?> toJson() => _$Data403ToJson(this);
}
