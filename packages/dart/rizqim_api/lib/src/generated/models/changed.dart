// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'changed.g.dart';

@JsonSerializable()
class Changed {
  const Changed({
    required this.ingredientId,
    required this.minQuantity,
    required this.previous,
  });

  factory Changed.fromJson(Map<String, Object?> json) =>
      _$ChangedFromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  @JsonKey(name: 'min_quantity')
  final String? minQuantity;
  final String? previous;

  Map<String, Object?> toJson() => _$ChangedToJson(this);
}
