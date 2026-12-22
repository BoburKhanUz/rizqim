// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'prices.g.dart';

@JsonSerializable()
class Prices {
  const Prices({required this.ingredientId, required this.price, this.note});

  factory Prices.fromJson(Map<String, Object?> json) => _$PricesFromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;

  /// So'm per base unit, a decimal string
  final String price;
  final String? note;

  Map<String, Object?> toJson() => _$PricesToJson(this);
}
