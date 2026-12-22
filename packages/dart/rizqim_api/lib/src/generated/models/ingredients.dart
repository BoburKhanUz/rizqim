// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredients.g.dart';

@JsonSerializable()
class Ingredients {
  const Ingredients({
    required this.id,
    required this.uuid,
    required this.name,
    required this.baseUnit,
    required this.kind,
    required this.supplierNote,
    required this.archived,
    required this.price,
    required this.priceSince,
    required this.priceMissing,
    required this.hasRecipe,
    required this.usedIn,
    required this.locked,
  });

  factory Ingredients.fromJson(Map<String, Object?> json) =>
      _$IngredientsFromJson(json);

  final int id;
  final String uuid;
  final String name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String kind;
  @JsonKey(name: 'supplier_note')
  final String? supplierNote;
  final bool archived;
  final String? price;
  @JsonKey(name: 'price_since')
  final String? priceSince;
  @JsonKey(name: 'price_missing')
  final bool priceMissing;
  @JsonKey(name: 'has_recipe')
  final bool hasRecipe;
  @JsonKey(name: 'used_in')
  final int usedIn;
  final bool locked;

  Map<String, Object?> toJson() => _$IngredientsToJson(this);
}
