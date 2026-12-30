// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe_unit.dart';

part 'lines33.g.dart';

@JsonSerializable()
class Lines33 {
  const Lines33({
    required this.ingredientId,
    required this.quantity,
    required this.unit,
    this.amount,
  });

  factory Lines33.fromJson(Map<String, Object?> json) =>
      _$Lines33FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String quantity;
  final RecipeUnit unit;
  final String? amount;

  Map<String, Object?> toJson() => _$Lines33ToJson(this);
}
