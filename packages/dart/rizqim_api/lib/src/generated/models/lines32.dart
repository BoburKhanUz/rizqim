// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lines32.g.dart';

@JsonSerializable()
class Lines32 {
  const Lines32({
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.quantity,
    this.amount,
    this.unitCost,
  });

  factory Lines32.fromJson(Map<String, Object?> json) =>
      _$Lines32FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String? name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String quantity;
  final String? amount;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;

  Map<String, Object?> toJson() => _$Lines32ToJson(this);
}
