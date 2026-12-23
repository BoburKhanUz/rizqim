// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredients6.g.dart';

@JsonSerializable()
class Ingredients6 {
  const Ingredients6({
    required this.reason,
    required this.reasonLabel,
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.quantity,
    this.amount,
    this.amountPartial,
  });

  factory Ingredients6.fromJson(Map<String, Object?> json) =>
      _$Ingredients6FromJson(json);

  final String reason;
  @JsonKey(name: 'reason_label')
  final String reasonLabel;
  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String? name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String quantity;
  final String? amount;
  @JsonKey(name: 'amount_partial')
  final bool? amountPartial;

  Map<String, Object?> toJson() => _$Ingredients6ToJson(this);
}
