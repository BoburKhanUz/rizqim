// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows.g.dart';

@JsonSerializable()
class Rows {
  const Rows({
    required this.productId,
    required this.productName,
    required this.categoryId,
    required this.categoryName,
    required this.variantId,
    required this.variantName,
    required this.unit,
    required this.price,
    required this.status,
    required this.unitCost,
    required this.foodCostPercent,
    required this.margin,
    required this.marginPercent,
    required this.lossMaking,
    required this.missing,
    required this.inherited,
    required this.recipeTarget,
    required this.recipeTargetId,
    required this.versionNo,
    required this.sharedRecipeWarning,
  });

  factory Rows.fromJson(Map<String, Object?> json) => _$RowsFromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'product_name')
  final String productName;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  @JsonKey(name: 'category_name')
  final String? categoryName;
  @JsonKey(name: 'variant_id')
  final int variantId;
  @JsonKey(name: 'variant_name')
  final String? variantName;
  final String unit;
  final String price;
  final String status;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;
  @JsonKey(name: 'food_cost_percent')
  final String? foodCostPercent;
  final String? margin;
  @JsonKey(name: 'margin_percent')
  final String? marginPercent;
  @JsonKey(name: 'loss_making')
  final bool lossMaking;
  final List<int> missing;
  final bool inherited;
  @JsonKey(name: 'recipe_target')
  final String? recipeTarget;
  @JsonKey(name: 'recipe_target_id')
  final int? recipeTargetId;
  @JsonKey(name: 'version_no')
  final int? versionNo;
  @JsonKey(name: 'shared_recipe_warning')
  final bool sharedRecipeWarning;

  Map<String, Object?> toJson() => _$RowsToJson(this);
}
