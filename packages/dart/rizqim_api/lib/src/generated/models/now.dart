// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'now.g.dart';

@JsonSerializable()
class Now {
  const Now({
    required this.dishes,
    required this.withRecipe,
    required this.noRecipe,
    required this.priceMissing,
    required this.lossMaking,
    required this.avgFoodCostPercent,
  });

  factory Now.fromJson(Map<String, Object?> json) => _$NowFromJson(json);

  final int dishes;
  @JsonKey(name: 'with_recipe')
  final int withRecipe;
  @JsonKey(name: 'no_recipe')
  final int noRecipe;
  @JsonKey(name: 'price_missing')
  final int priceMissing;
  @JsonKey(name: 'loss_making')
  final int lossMaking;
  @JsonKey(name: 'avg_food_cost_percent')
  final String? avgFoodCostPercent;

  Map<String, Object?> toJson() => _$NowToJson(this);
}
