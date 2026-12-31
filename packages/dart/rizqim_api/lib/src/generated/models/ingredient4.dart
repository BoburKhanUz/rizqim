// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredient4.g.dart';

@JsonSerializable()
class Ingredient4 {
  const Ingredient4({required this.id, required this.name});

  factory Ingredient4.fromJson(Map<String, Object?> json) =>
      _$Ingredient4FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$Ingredient4ToJson(this);
}
