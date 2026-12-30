// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'banquet_lines10.g.dart';

@JsonSerializable()
class BanquetLines10 {
  const BanquetLines10({
    required this.kind,
    required this.name,
    required this.quantity,
    required this.unit,
    required this.amount,
  });

  factory BanquetLines10.fromJson(Map<String, Object?> json) =>
      _$BanquetLines10FromJson(json);

  final String kind;
  final String name;
  final String quantity;
  final String unit;
  final String amount;

  Map<String, Object?> toJson() => _$BanquetLines10ToJson(this);
}
