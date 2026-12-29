// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'rows.dart';
import 'modifiers4.dart';
import 'summary2.dart';
import 'missing_ingredients.dart';

part 'data134.g.dart';

@JsonSerializable()
class Data134 {
  const Data134({
    required this.rows,
    required this.modifiers,
    required this.summary,
    required this.missingIngredients,
    required this.generatedAt,
  });

  factory Data134.fromJson(Map<String, Object?> json) =>
      _$Data134FromJson(json);

  final List<Rows> rows;
  final List<Modifiers4> modifiers;
  final Summary2 summary;
  @JsonKey(name: 'missing_ingredients')
  final List<MissingIngredients> missingIngredients;
  @JsonKey(name: 'generated_at')
  final String generatedAt;

  Map<String, Object?> toJson() => _$Data134ToJson(this);
}
