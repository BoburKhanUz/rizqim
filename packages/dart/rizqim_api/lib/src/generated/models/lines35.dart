// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'new_value5.dart';
import 'stock_row_unit.dart';

part 'lines35.g.dart';

@JsonSerializable()
class Lines35 {
  const Lines35({
    required this.key,
    required this.quantity,
    required this.unit,
    this.ingredientId,
    this.newValue,
    this.amount,
    this.packEach,
    this.stockQuantity,
    this.packConfirmed,
    this.free,
  });

  factory Lines35.fromJson(Map<String, Object?> json) =>
      _$Lines35FromJson(json);

  final String key;
  @JsonKey(name: 'ingredient_id')
  final int? ingredientId;

  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  @JsonKey(name: 'new')
  final NewValue5? newValue;
  final String quantity;
  final StockRowUnit unit;
  final String? amount;
  @JsonKey(name: 'pack_each')
  final String? packEach;
  @JsonKey(name: 'stock_quantity')
  final String? stockQuantity;
  @JsonKey(name: 'pack_confirmed')
  final bool? packConfirmed;
  final bool? free;

  Map<String, Object?> toJson() => _$Lines35ToJson(this);
}
