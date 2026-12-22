// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredient.dart';
import 'recipe.dart';
import 'recipe_unit.dart';

part 'recipe_line.g.dart';

@JsonSerializable()
class RecipeLine {
  const RecipeLine({
    required this.id,
    required this.storeId,
    required this.recipeId,
    required this.ingredientId,
    required this.quantity,
    required this.unit,
    required this.lossPercent,
    required this.sortOrder,
    this.recipe,
    this.ingredient,
  });

  factory RecipeLine.fromJson(Map<String, Object?> json) =>
      _$RecipeLineFromJson(json);

  final int id;
  @JsonKey(name: 'store_id')
  final int storeId;
  @JsonKey(name: 'recipe_id')
  final int recipeId;
  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String quantity;
  final RecipeUnit unit;
  @JsonKey(name: 'loss_percent')
  final String lossPercent;
  @JsonKey(name: 'sort_order')
  final int sortOrder;
  final Recipe? recipe;
  final Ingredient? ingredient;

  Map<String, Object?> toJson() => _$RecipeLineToJson(this);
}
