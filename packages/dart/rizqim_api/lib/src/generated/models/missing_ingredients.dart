// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'missing_ingredients.g.dart';

@JsonSerializable()
class MissingIngredients {
  const MissingIngredients({required this.id, required this.name});

  factory MissingIngredients.fromJson(Map<String, Object?> json) =>
      _$MissingIngredientsFromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$MissingIngredientsToJson(this);
}
