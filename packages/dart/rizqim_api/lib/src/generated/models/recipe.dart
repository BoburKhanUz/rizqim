// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines.dart';

part 'recipe.g.dart';

@JsonSerializable()
class Recipe {
  const Recipe({
    required this.id,
    required this.uuid,
    required this.versionNo,
    required this.validFrom,
    required this.validTo,
    required this.yieldQuantity,
    required this.yieldUnit,
    required this.source,
    required this.note,
    required this.unitCost,
    required this.status,
    required this.missing,
    required this.lines,
  });

  factory Recipe.fromJson(Map<String, Object?> json) => _$RecipeFromJson(json);

  final int id;
  final String uuid;
  @JsonKey(name: 'version_no')
  final int versionNo;
  @JsonKey(name: 'valid_from')
  final String validFrom;
  @JsonKey(name: 'valid_to')
  final String? validTo;
  @JsonKey(name: 'yield_quantity')
  final String yieldQuantity;
  @JsonKey(name: 'yield_unit')
  final String yieldUnit;
  final String source;
  final String? note;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;
  final String status;
  final List<int> missing;
  final List<Lines> lines;

  Map<String, Object?> toJson() => _$RecipeToJson(this);
}
