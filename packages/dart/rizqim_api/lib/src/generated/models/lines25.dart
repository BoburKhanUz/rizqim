// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe_unit.dart';

part 'lines25.g.dart';

@JsonSerializable()
class Lines25 {
  const Lines25({
    required this.ingredientId,
    required this.quantity,
    required this.unit,
    this.amount,
  });

  factory Lines25.fromJson(Map<String, Object?> json) =>
      _$Lines25FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String quantity;
  final RecipeUnit unit;
  final String? amount;

  Map<String, Object?> toJson() => _$Lines25ToJson(this);
}
