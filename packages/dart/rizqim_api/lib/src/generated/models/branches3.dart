// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'tariff.dart';
import 'table.dart';

part 'branches3.g.dart';

@JsonSerializable()
class Branches3 {
  const Branches3({
    required this.id,
    required this.name,
    required this.works,
    required this.hasPoint,
    required this.radiusKm,
    required this.tariff,
    required this.table,
  });

  factory Branches3.fromJson(Map<String, Object?> json) =>
      _$Branches3FromJson(json);

  final int id;
  final String name;
  final bool works;
  @JsonKey(name: 'has_point')
  final bool hasPoint;
  @JsonKey(name: 'radius_km')
  final num radiusKm;
  final Tariff? tariff;
  final List<Table>? table;

  Map<String, Object?> toJson() => _$Branches3ToJson(this);
}
