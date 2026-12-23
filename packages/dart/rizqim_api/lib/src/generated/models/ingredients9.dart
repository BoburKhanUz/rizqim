// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredients9.g.dart';

@JsonSerializable()
class Ingredients9 {
  const Ingredients9({
    required this.key,
    required this.name,
    required this.unit,
    required this.perKg,
    required this.quantity,
  });

  factory Ingredients9.fromJson(Map<String, Object?> json) =>
      _$Ingredients9FromJson(json);

  final String key;
  final String name;
  final String unit;
  @JsonKey(name: 'per_kg')
  final String perKg;
  final String quantity;

  Map<String, Object?> toJson() => _$Ingredients9ToJson(this);
}
