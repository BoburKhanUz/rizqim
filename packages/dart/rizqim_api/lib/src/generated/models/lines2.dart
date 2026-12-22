// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lines2.g.dart';

@JsonSerializable()
class Lines2 {
  const Lines2({
    required this.name,
    required this.ingredientId,
    required this.exists,
    required this.quantity,
    required this.unit,
    required this.baseUnit,
    required this.unitConflict,
  });

  factory Lines2.fromJson(Map<String, Object?> json) => _$Lines2FromJson(json);

  final String name;
  @JsonKey(name: 'ingredient_id')
  final int? ingredientId;
  final bool exists;
  final String quantity;
  final String unit;
  @JsonKey(name: 'base_unit')
  final String baseUnit;
  @JsonKey(name: 'unit_conflict')
  final bool unitConflict;

  Map<String, Object?> toJson() => _$Lines2ToJson(this);
}
