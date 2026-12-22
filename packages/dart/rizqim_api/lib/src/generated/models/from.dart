// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe_target.dart';

part 'from.g.dart';

@JsonSerializable()
class From {
  const From({required this.target, required this.id});

  factory From.fromJson(Map<String, Object?> json) => _$FromFromJson(json);

  final RecipeTarget target;
  final int id;

  Map<String, Object?> toJson() => _$FromToJson(this);
}
