// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredient2.g.dart';

@JsonSerializable()
class Ingredient2 {
  const Ingredient2({
    required this.id,
    required this.name,
    required this.baseUnit,
    required this.kind,
  });

  factory Ingredient2.fromJson(Map<String, Object?> json) =>
      _$Ingredient2FromJson(json);

  final int id;
  final String name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String kind;

  Map<String, Object?> toJson() => _$Ingredient2ToJson(this);
}
