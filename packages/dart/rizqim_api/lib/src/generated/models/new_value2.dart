// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_unit.dart';
import 'stock_row_unit.dart';

part 'new_value2.g.dart';

@JsonSerializable()
class NewValue2 {
  const NewValue2({
    required this.name,
    required this.baseUnit,
    required this.unit,
  });

  factory NewValue2.fromJson(Map<String, Object?> json) =>
      _$NewValue2FromJson(json);

  final String name;
  @JsonKey(name: 'base_unit')
  final MenuUnit baseUnit;
  final StockRowUnit unit;

  Map<String, Object?> toJson() => _$NewValue2ToJson(this);
}
