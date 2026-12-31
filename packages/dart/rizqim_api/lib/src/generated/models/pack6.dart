// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stock_pack_unit.dart';

part 'pack6.g.dart';

@JsonSerializable()
class Pack6 {
  const Pack6({
    required this.count,
    required this.unit,
    required this.label,
    required this.each,
  });

  factory Pack6.fromJson(Map<String, Object?> json) => _$Pack6FromJson(json);

  final String count;
  final StockPackUnit unit;
  final String label;
  final String? each;

  Map<String, Object?> toJson() => _$Pack6ToJson(this);
}
