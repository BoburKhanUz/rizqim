// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_unit.dart';
import 'stock_row_unit.dart';

part 'new_value.g.dart';

@JsonSerializable()
class NewValue {
  const NewValue({
    required this.name,
    required this.baseUnit,
    required this.unit,
  });

  factory NewValue.fromJson(Map<String, Object?> json) =>
      _$NewValueFromJson(json);

  final String name;
  @JsonKey(name: 'base_unit')
  final MenuUnit baseUnit;
  final StockRowUnit unit;

  Map<String, Object?> toJson() => _$NewValueToJson(this);
}
