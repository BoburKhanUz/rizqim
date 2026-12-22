// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'variants2.dart';

part 'targets.g.dart';

@JsonSerializable()
class Targets {
  const Targets({
    required this.target,
    required this.id,
    required this.name,
    required this.categoryId,
    required this.categoryName,
    required this.groupName,
    required this.price,
    required this.unit,
    required this.isActive,
    required this.hasRecipe,
    required this.variants,
  });

  factory Targets.fromJson(Map<String, Object?> json) =>
      _$TargetsFromJson(json);

  final String target;
  final int id;
  final String name;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  @JsonKey(name: 'category_name')
  final String? categoryName;
  @JsonKey(name: 'group_name')
  final String? groupName;
  final String? price;
  final String unit;
  @JsonKey(name: 'is_active')
  final bool isActive;
  @JsonKey(name: 'has_recipe')
  final bool hasRecipe;
  final List<Variants2> variants;

  Map<String, Object?> toJson() => _$TargetsToJson(this);
}
