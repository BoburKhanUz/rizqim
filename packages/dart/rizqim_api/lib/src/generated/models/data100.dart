// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'recipe4.dart';
import 'inherited4.dart';
import 'versions4.dart';

part 'data100.g.dart';

@JsonSerializable()
class Data100 {
  const Data100({
    required this.target,
    required this.targetId,
    required this.name,
    required this.yieldUnit,
    required this.yieldInBatchUnits,
    required this.recipe,
    required this.inherited,
    required this.versions,
  });

  factory Data100.fromJson(Map<String, Object?> json) =>
      _$Data100FromJson(json);

  final String target;
  @JsonKey(name: 'target_id')
  final int targetId;
  final String name;
  @JsonKey(name: 'yield_unit')
  final String yieldUnit;
  @JsonKey(name: 'yield_in_batch_units')
  final bool yieldInBatchUnits;
  final Recipe4? recipe;
  final Inherited4? inherited;
  final List<Versions4> versions;

  Map<String, Object?> toJson() => _$Data100ToJson(this);
}
