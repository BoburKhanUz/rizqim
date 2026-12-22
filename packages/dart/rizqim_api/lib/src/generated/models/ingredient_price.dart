// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredient.dart';
import 'user.dart';

part 'ingredient_price.g.dart';

@JsonSerializable()
class IngredientPrice {
  const IngredientPrice({
    required this.id,
    required this.storeId,
    required this.ingredientId,
    required this.price,
    required this.effectiveFrom,
    required this.source,
    required this.note,
    required this.createdBy,
    required this.createdAt,
    this.ingredient,
    this.author,
  });

  factory IngredientPrice.fromJson(Map<String, Object?> json) =>
      _$IngredientPriceFromJson(json);

  final int id;
  @JsonKey(name: 'store_id')
  final int storeId;
  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String price;
  @JsonKey(name: 'effective_from')
  final DateTime effectiveFrom;
  final String source;
  final String? note;
  @JsonKey(name: 'created_by')
  final int? createdBy;
  @JsonKey(name: 'created_at')
  final DateTime? createdAt;
  final Ingredient? ingredient;
  final User? author;

  Map<String, Object?> toJson() => _$IngredientPriceToJson(this);
}
