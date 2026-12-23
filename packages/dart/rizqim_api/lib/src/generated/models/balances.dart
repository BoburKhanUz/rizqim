// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'balances.g.dart';

@JsonSerializable()
class Balances {
  const Balances({
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.archived,
    required this.quantity,
    required this.negative,
    required this.moved,
    required this.lastInAt,
    required this.lastMovementAt,
    required this.minQuantity,
    required this.low,
    required this.daysLeft,
    this.avgCost,
    this.value,
  });

  factory Balances.fromJson(Map<String, Object?> json) =>
      _$BalancesFromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final bool archived;
  final String quantity;
  final bool negative;
  final bool moved;
  @JsonKey(name: 'last_in_at')
  final String? lastInAt;
  @JsonKey(name: 'last_movement_at')
  final String? lastMovementAt;
  @JsonKey(name: 'min_quantity')
  final String? minQuantity;
  final bool low;
  @JsonKey(name: 'days_left')
  final String? daysLeft;
  @JsonKey(name: 'avg_cost')
  final String? avgCost;
  final String? value;

  Map<String, Object?> toJson() => _$BalancesToJson(this);
}
