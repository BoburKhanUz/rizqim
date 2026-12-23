// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe_unit.dart';

part 'items11.g.dart';

@JsonSerializable()
class Items11 {
  const Items11({required this.ingredientId, this.minQuantity, this.unit});

  factory Items11.fromJson(Map<String, Object?> json) =>
      _$Items11FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  @JsonKey(name: 'min_quantity')
  final String? minQuantity;
  final RecipeUnit? unit;

  Map<String, Object?> toJson() => _$Items11ToJson(this);
}
