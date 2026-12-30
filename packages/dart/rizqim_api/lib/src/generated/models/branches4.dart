// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'tariff2.dart';
import 'table2.dart';

part 'branches4.g.dart';

@JsonSerializable()
class Branches4 {
  const Branches4({
    required this.id,
    required this.name,
    required this.works,
    required this.hasPoint,
    required this.radiusKm,
    required this.tariff,
    required this.table,
  });

  factory Branches4.fromJson(Map<String, Object?> json) =>
      _$Branches4FromJson(json);

  final int id;
  final String name;
  final bool works;
  @JsonKey(name: 'has_point')
  final bool hasPoint;
  @JsonKey(name: 'radius_km')
  final num radiusKm;
  final Tariff2? tariff;
  final List<Table2>? table;

  Map<String, Object?> toJson() => _$Branches4ToJson(this);
}
