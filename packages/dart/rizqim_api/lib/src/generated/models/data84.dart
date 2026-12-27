// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredients.dart';

part 'data84.g.dart';

@JsonSerializable()
class Data84 {
  const Data84({required this.ingredients});

  factory Data84.fromJson(Map<String, Object?> json) => _$Data84FromJson(json);

  final List<Ingredients> ingredients;

  Map<String, Object?> toJson() => _$Data84ToJson(this);
}
