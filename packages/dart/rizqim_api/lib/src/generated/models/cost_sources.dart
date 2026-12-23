// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ledger_average.dart';
import 'mixed.dart';
import 'recipe_price.dart';

part 'cost_sources.g.dart';

@JsonSerializable()
class CostSources {
  const CostSources({
    required this.ledgerAverage,
    required this.mixed,
    required this.recipePrice,
  });

  factory CostSources.fromJson(Map<String, Object?> json) =>
      _$CostSourcesFromJson(json);

  @JsonKey(name: 'ledger_average')
  final LedgerAverage ledgerAverage;
  final Mixed mixed;
  @JsonKey(name: 'recipe_price')
  final RecipePrice recipePrice;

  Map<String, Object?> toJson() => _$CostSourcesToJson(this);
}
