// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines2.dart';

part 'data121.g.dart';

@JsonSerializable()
class Data121 {
  const Data121({
    required this.productId,
    required this.productName,
    required this.inCalculator,
    required this.personsPerKg,
    required this.yieldQuantity,
    required this.yieldUnit,
    required this.yieldMissing,
    required this.portionGrams,
    required this.currentVersion,
    required this.lines,
  });

  factory Data121.fromJson(Map<String, Object?> json) =>
      _$Data121FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'product_name')
  final String productName;
  @JsonKey(name: 'in_calculator')
  final bool inCalculator;
  @JsonKey(name: 'persons_per_kg')
  final String personsPerKg;
  @JsonKey(name: 'yield_quantity')
  final String? yieldQuantity;
  @JsonKey(name: 'yield_unit')
  final String yieldUnit;
  @JsonKey(name: 'yield_missing')
  final bool yieldMissing;
  @JsonKey(name: 'portion_grams')
  final int? portionGrams;
  @JsonKey(name: 'current_version')
  final int currentVersion;
  final List<Lines2> lines;

  Map<String, Object?> toJson() => _$Data121ToJson(this);
}
