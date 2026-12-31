// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lines38.g.dart';

@JsonSerializable()
class Lines38 {
  const Lines38({
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.quantity,
    this.amount,
    this.unitCost,
  });

  factory Lines38.fromJson(Map<String, Object?> json) =>
      _$Lines38FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String? name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String quantity;
  final String? amount;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;

  Map<String, Object?> toJson() => _$Lines38ToJson(this);
}
