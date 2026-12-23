// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredients6.dart';
import 'dishes5.dart';

part 'data279.g.dart';

@JsonSerializable()
class Data279 {
  const Data279({
    required this.branchId,
    required this.seesMoney,
    required this.from,
    required this.to,
    required this.ingredients,
    required this.dishes,
    this.ingredientsAmount,
    this.ingredientsAmountPartial,
    this.dishesAmount,
    this.dishesAmountPartial,
    this.unsoldAmount,
    this.unsoldAmountPartial,
  });

  factory Data279.fromJson(Map<String, Object?> json) =>
      _$Data279FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final String from;
  final String to;
  final List<Ingredients6> ingredients;
  final List<Dishes5> dishes;
  @JsonKey(name: 'ingredients_amount')
  final String? ingredientsAmount;
  @JsonKey(name: 'ingredients_amount_partial')
  final bool? ingredientsAmountPartial;
  @JsonKey(name: 'dishes_amount')
  final String? dishesAmount;
  @JsonKey(name: 'dishes_amount_partial')
  final bool? dishesAmountPartial;
  @JsonKey(name: 'unsold_amount')
  final String? unsoldAmount;
  @JsonKey(name: 'unsold_amount_partial')
  final bool? unsoldAmountPartial;

  Map<String, Object?> toJson() => _$Data279ToJson(this);
}
