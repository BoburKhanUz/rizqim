// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lines3.g.dart';

@JsonSerializable()
class Lines3 {
  const Lines3({
    required this.name,
    required this.baseUnit,
    required this.kind,
    required this.archived,
    required this.ingredientId,
    required this.quantity,
    required this.unit,
    required this.lossPercent,
    required this.grossQuantity,
    required this.unitPrice,
    required this.cost,
    required this.priceMissing,
  });

  factory Lines3.fromJson(Map<String, Object?> json) => _$Lines3FromJson(json);

  final String name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String? kind;
  final bool archived;
  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String quantity;
  final String unit;
  @JsonKey(name: 'loss_percent')
  final String lossPercent;
  @JsonKey(name: 'gross_quantity')
  final String? grossQuantity;
  @JsonKey(name: 'unit_price')
  final String? unitPrice;
  final String? cost;
  @JsonKey(name: 'price_missing')
  final bool priceMissing;

  Map<String, Object?> toJson() => _$Lines3ToJson(this);
}
