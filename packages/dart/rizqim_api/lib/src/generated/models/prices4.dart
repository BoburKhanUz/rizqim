// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'prices4.g.dart';

@JsonSerializable()
class Prices4 {
  const Prices4({required this.ingredientId, required this.price});

  factory Prices4.fromJson(Map<String, Object?> json) =>
      _$Prices4FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;

  /// So'm per base unit, a decimal string
  final String price;

  Map<String, Object?> toJson() => _$Prices4ToJson(this);
}
