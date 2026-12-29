// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredient2.dart';
import 'prices2.dart';

part 'data128.g.dart';

@JsonSerializable()
class Data128 {
  const Data128({required this.ingredient, required this.prices});

  factory Data128.fromJson(Map<String, Object?> json) =>
      _$Data128FromJson(json);

  final Ingredient2 ingredient;
  final List<Prices2> prices;

  Map<String, Object?> toJson() => _$Data128ToJson(this);
}
