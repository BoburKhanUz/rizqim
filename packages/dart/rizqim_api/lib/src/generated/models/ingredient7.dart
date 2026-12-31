// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredient7.g.dart';

@JsonSerializable()
class Ingredient7 {
  const Ingredient7({required this.id, required this.name});

  factory Ingredient7.fromJson(Map<String, Object?> json) =>
      _$Ingredient7FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$Ingredient7ToJson(this);
}
