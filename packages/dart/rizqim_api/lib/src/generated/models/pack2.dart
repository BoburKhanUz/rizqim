// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stock_pack_unit.dart';

part 'pack2.g.dart';

@JsonSerializable()
class Pack2 {
  const Pack2({
    required this.count,
    required this.unit,
    required this.label,
    required this.each,
  });

  factory Pack2.fromJson(Map<String, Object?> json) => _$Pack2FromJson(json);

  final String count;
  final StockPackUnit unit;
  final String label;
  final String? each;

  Map<String, Object?> toJson() => _$Pack2ToJson(this);
}
