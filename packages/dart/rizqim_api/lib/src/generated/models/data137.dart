// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe.dart';
import 'inherited.dart';
import 'versions.dart';

part 'data137.g.dart';

@JsonSerializable()
class Data137 {
  const Data137({
    required this.saved,
    required this.target,
    required this.targetId,
    required this.name,
    required this.yieldUnit,
    required this.yieldInBatchUnits,
    required this.recipe,
    required this.inherited,
    required this.versions,
  });

  factory Data137.fromJson(Map<String, Object?> json) =>
      _$Data137FromJson(json);

  final bool saved;
  final String target;
  @JsonKey(name: 'target_id')
  final int targetId;
  final String name;
  @JsonKey(name: 'yield_unit')
  final String yieldUnit;
  @JsonKey(name: 'yield_in_batch_units')
  final bool yieldInBatchUnits;
  final Recipe? recipe;
  final Inherited? inherited;
  final List<Versions> versions;

  Map<String, Object?> toJson() => _$Data137ToJson(this);
}
