// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'variants2.g.dart';

@JsonSerializable()
class Variants2 {
  const Variants2({
    required this.id,
    required this.name,
    required this.price,
    required this.unit,
    required this.isActive,
    required this.hasRecipe,
  });

  factory Variants2.fromJson(Map<String, Object?> json) =>
      _$Variants2FromJson(json);

  final int id;
  final String? name;
  final String price;
  final String unit;
  @JsonKey(name: 'is_active')
  final bool isActive;
  @JsonKey(name: 'has_recipe')
  final bool hasRecipe;

  Map<String, Object?> toJson() => _$Variants2ToJson(this);
}
