// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'recipe_price.g.dart';

@JsonSerializable()
class RecipePrice {
  const RecipePrice({required this.cost, required this.share});

  factory RecipePrice.fromJson(Map<String, Object?> json) =>
      _$RecipePriceFromJson(json);

  final String cost;
  final String? share;

  Map<String, Object?> toJson() => _$RecipePriceToJson(this);
}
