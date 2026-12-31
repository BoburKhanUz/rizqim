// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe_unit.dart';

part 'lines44.g.dart';

@JsonSerializable()
class Lines44 {
  const Lines44({
    required this.ingredientId,
    required this.quantity,
    required this.unit,
  });

  factory Lines44.fromJson(Map<String, Object?> json) =>
      _$Lines44FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String quantity;
  final RecipeUnit unit;

  Map<String, Object?> toJson() => _$Lines44ToJson(this);
}
