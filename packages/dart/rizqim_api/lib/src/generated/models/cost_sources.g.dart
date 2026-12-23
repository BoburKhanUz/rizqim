// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'cost_sources.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

CostSources _$CostSourcesFromJson(Map<String, dynamic> json) => CostSources(
  ledgerAverage: LedgerAverage.fromJson(
    json['ledger_average'] as Map<String, dynamic>,
  ),
  mixed: Mixed.fromJson(json['mixed'] as Map<String, dynamic>),
  recipePrice: RecipePrice.fromJson(
    json['recipe_price'] as Map<String, dynamic>,
  ),
);

Map<String, dynamic> _$CostSourcesToJson(CostSources instance) =>
    <String, dynamic>{
      'ledger_average': instance.ledgerAverage,
      'mixed': instance.mixed,
      'recipe_price': instance.recipePrice,
    };
