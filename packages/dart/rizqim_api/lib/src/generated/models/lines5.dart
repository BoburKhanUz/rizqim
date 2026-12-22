// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe_unit.dart';

part 'lines5.g.dart';

@JsonSerializable()
class Lines5 {
  const Lines5({
    required this.ingredientId,
    required this.quantity,
    required this.unit,
    this.lossPercent,
  });

  factory Lines5.fromJson(Map<String, Object?> json) => _$Lines5FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;

  /// As the cook says it: 150 (g); up to 3 decimals; negative only in a modifier's recipe
  final num quantity;
  final RecipeUnit unit;

  /// Cleaning and cooking loss, 0..95 %
  @JsonKey(name: 'loss_percent')
  final num? lossPercent;

  Map<String, Object?> toJson() => _$Lines5ToJson(this);
}
