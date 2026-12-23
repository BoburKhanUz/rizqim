// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entered_by3.dart';

part 'lines26.g.dart';

@JsonSerializable()
class Lines26 {
  const Lines26({
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.counted,
    required this.expected,
    required this.difference,
    required this.enteredBy,
  });

  factory Lines26.fromJson(Map<String, Object?> json) =>
      _$Lines26FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String? name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  final String counted;
  final String expected;
  final String difference;
  @JsonKey(name: 'entered_by')
  final EnteredBy3? enteredBy;

  Map<String, Object?> toJson() => _$Lines26ToJson(this);
}
