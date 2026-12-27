// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredients.dart';

part 'data85.g.dart';

@JsonSerializable()
class Data85 {
  const Data85({required this.ingredients});

  factory Data85.fromJson(Map<String, Object?> json) => _$Data85FromJson(json);

  final List<Ingredients> ingredients;

  Map<String, Object?> toJson() => _$Data85ToJson(this);
}
