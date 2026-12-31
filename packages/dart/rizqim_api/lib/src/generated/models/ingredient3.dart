// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredient3.g.dart';

@JsonSerializable()
class Ingredient3 {
  const Ingredient3({required this.id, required this.name});

  factory Ingredient3.fromJson(Map<String, Object?> json) =>
      _$Ingredient3FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$Ingredient3ToJson(this);
}
