// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stock_pack_unit.dart';

part 'pack3.g.dart';

@JsonSerializable()
class Pack3 {
  const Pack3({
    required this.count,
    required this.unit,
    required this.label,
    required this.each,
  });

  factory Pack3.fromJson(Map<String, Object?> json) => _$Pack3FromJson(json);

  final String count;
  final StockPackUnit unit;
  final String label;
  final String? each;

  Map<String, Object?> toJson() => _$Pack3ToJson(this);
}
