// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredients.dart';

part 'data155.g.dart';

@JsonSerializable()
class Data155 {
  const Data155({required this.ingredients});

  factory Data155.fromJson(Map<String, Object?> json) =>
      _$Data155FromJson(json);

  final List<Ingredients> ingredients;

  Map<String, Object?> toJson() => _$Data155ToJson(this);
}
