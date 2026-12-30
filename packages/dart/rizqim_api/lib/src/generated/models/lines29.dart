// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lines29.g.dart';

@JsonSerializable()
class Lines29 {
  const Lines29({
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.quantity,
  });

  factory Lines29.fromJson(Map<String, Object?> json) =>
      _$Lines29FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String? name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String quantity;

  Map<String, Object?> toJson() => _$Lines29ToJson(this);
}
