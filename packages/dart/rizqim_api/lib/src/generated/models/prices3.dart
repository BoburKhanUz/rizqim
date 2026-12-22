// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'prices3.g.dart';

@JsonSerializable()
class Prices3 {
  const Prices3({
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.priceNow,
    required this.priceIf,
  });

  factory Prices3.fromJson(Map<String, Object?> json) =>
      _$Prices3FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String name;
  @JsonKey(name: 'base_unit')
  final String baseUnit;
  @JsonKey(name: 'price_now')
  final String? priceNow;
  @JsonKey(name: 'price_if')
  final String priceIf;

  Map<String, Object?> toJson() => _$Prices3ToJson(this);
}
