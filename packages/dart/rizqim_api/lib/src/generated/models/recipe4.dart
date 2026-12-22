// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines6.dart';

part 'recipe4.g.dart';

@JsonSerializable()
class Recipe4 {
  const Recipe4({
    required this.id,
    required this.uuid,
    required this.versionNo,
    required this.validFrom,
    required this.validTo,
    required this.yieldQuantity,
    required this.yieldUnit,
    required this.source,
    required this.note,
    required this.unitCost,
    required this.status,
    required this.missing,
    required this.lines,
  });

  factory Recipe4.fromJson(Map<String, Object?> json) =>
      _$Recipe4FromJson(json);

  final int id;
  final String uuid;
  @JsonKey(name: 'version_no')
  final int versionNo;
  @JsonKey(name: 'valid_from')
  final String validFrom;
  @JsonKey(name: 'valid_to')
  final String? validTo;
  @JsonKey(name: 'yield_quantity')
  final String yieldQuantity;
  @JsonKey(name: 'yield_unit')
  final String yieldUnit;
  final String source;
  final String? note;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;
  final String status;
  final List<int> missing;
  final List<Lines6> lines;

  Map<String, Object?> toJson() => _$Recipe4ToJson(this);
}
