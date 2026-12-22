// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'recipe_line.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

RecipeLine _$RecipeLineFromJson(Map<String, dynamic> json) => RecipeLine(
  id: (json['id'] as num).toInt(),
  storeId: (json['store_id'] as num).toInt(),
  recipeId: (json['recipe_id'] as num).toInt(),
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
  lossPercent: json['loss_percent'] as String,
  sortOrder: (json['sort_order'] as num).toInt(),
  recipe: json['recipe'] == null
      ? null
      : Recipe.fromJson(json['recipe'] as Map<String, dynamic>),
  ingredient: json['ingredient'] == null
      ? null
      : Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$RecipeLineToJson(RecipeLine instance) =>
    <String, dynamic>{
      'id': instance.id,
      'store_id': instance.storeId,
      'recipe_id': instance.recipeId,
      'ingredient_id': instance.ingredientId,
      'quantity': instance.quantity,
      'unit': instance.unit,
      'loss_percent': instance.lossPercent,
      'sort_order': instance.sortOrder,
      'recipe': instance.recipe,
      'ingredient': instance.ingredient,
    };
