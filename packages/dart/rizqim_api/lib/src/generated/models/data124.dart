// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredient.dart';

part 'data124.g.dart';

@JsonSerializable()
class Data124 {
  const Data124({required this.changed, required this.ingredient});

  factory Data124.fromJson(Map<String, Object?> json) =>
      _$Data124FromJson(json);

  final bool changed;
  final Ingredient ingredient;

  Map<String, Object?> toJson() => _$Data124ToJson(this);
}
