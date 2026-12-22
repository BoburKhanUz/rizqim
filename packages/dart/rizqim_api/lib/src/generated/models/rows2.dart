// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows2.g.dart';

@JsonSerializable()
class Rows2 {
  const Rows2({
    required this.productId,
    required this.productName,
    required this.categoryId,
    required this.categoryName,
    required this.variantId,
    required this.variantName,
    required this.unit,
    required this.price,
    required this.inherited,
    required this.recipeTarget,
    required this.recipeTargetId,
    required this.versionNo,
    required this.statusNow,
    required this.statusIf,
    required this.unitCostNow,
    required this.unitCostIf,
    required this.foodCostPercentNow,
    required this.foodCostPercentIf,
    required this.marginNow,
    required this.marginIf,
    required this.marginPercentNow,
    required this.marginPercentIf,
    required this.delta,
    required this.affected,
  });

  factory Rows2.fromJson(Map<String, Object?> json) => _$Rows2FromJson(json);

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
  final bool inherited;
  @JsonKey(name: 'recipe_target')
  final String? recipeTarget;
  @JsonKey(name: 'recipe_target_id')
  final int? recipeTargetId;
  @JsonKey(name: 'version_no')
  final int? versionNo;
  @JsonKey(name: 'status_now')
  final String statusNow;
  @JsonKey(name: 'status_if')
  final String statusIf;
  @JsonKey(name: 'unit_cost_now')
  final String? unitCostNow;
  @JsonKey(name: 'unit_cost_if')
  final String? unitCostIf;
  @JsonKey(name: 'food_cost_percent_now')
  final String? foodCostPercentNow;
  @JsonKey(name: 'food_cost_percent_if')
  final String? foodCostPercentIf;
  @JsonKey(name: 'margin_now')
  final String? marginNow;
  @JsonKey(name: 'margin_if')
  final String? marginIf;
  @JsonKey(name: 'margin_percent_now')
  final String? marginPercentNow;
  @JsonKey(name: 'margin_percent_if')
  final String? marginPercentIf;
  final String? delta;
  final bool affected;

  Map<String, Object?> toJson() => _$Rows2ToJson(this);
}
