// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'products10.g.dart';

@JsonSerializable()
class Products10 {
  const Products10({
    required this.name,
    required this.quantity,
    required this.revenue,
    required this.orders,
  });

  factory Products10.fromJson(Map<String, Object?> json) =>
      _$Products10FromJson(json);

  final String name;
  final num quantity;
  final String revenue;
  final int orders;

  Map<String, Object?> toJson() => _$Products10ToJson(this);
}
