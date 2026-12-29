// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe3.dart';
import 'inherited3.dart';
import 'versions3.dart';

part 'data140.g.dart';

@JsonSerializable()
class Data140 {
  const Data140({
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

  factory Data140.fromJson(Map<String, Object?> json) =>
      _$Data140FromJson(json);

  final bool saved;
  final String target;
  @JsonKey(name: 'target_id')
  final int targetId;
  final String name;
  @JsonKey(name: 'yield_unit')
  final String yieldUnit;
  @JsonKey(name: 'yield_in_batch_units')
  final bool yieldInBatchUnits;
  final Recipe3? recipe;
  final Inherited3? inherited;
  final List<Versions3> versions;

  Map<String, Object?> toJson() => _$Data140ToJson(this);
}
