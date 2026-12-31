// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stock_row_unit.dart';

part 'units4.g.dart';

@JsonSerializable()
class Units4 {
  const Units4({required this.unit, required this.label, required this.each});

  factory Units4.fromJson(Map<String, Object?> json) => _$Units4FromJson(json);

  final StockRowUnit unit;
  final String label;
  final String? each;

  Map<String, Object?> toJson() => _$Units4ToJson(this);
}
