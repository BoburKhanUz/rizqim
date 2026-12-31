// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_unit.dart';
import 'stock_row_unit.dart';

part 'new_value7.g.dart';

@JsonSerializable()
class NewValue7 {
  const NewValue7({
    required this.name,
    required this.baseUnit,
    required this.unit,
  });

  factory NewValue7.fromJson(Map<String, Object?> json) =>
      _$NewValue7FromJson(json);

  final String name;
  @JsonKey(name: 'base_unit')
  final MenuUnit baseUnit;
  final StockRowUnit unit;

  Map<String, Object?> toJson() => _$NewValue7ToJson(this);
}
