// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingredients.dart';

part 'data73.g.dart';

@JsonSerializable()
class Data73 {
  const Data73({required this.ingredients});

  factory Data73.fromJson(Map<String, Object?> json) => _$Data73FromJson(json);

  final List<Ingredients> ingredients;

  Map<String, Object?> toJson() => _$Data73ToJson(this);
}
