// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'top_products2.g.dart';

@JsonSerializable()
class TopProducts2 {
  const TopProducts2({
    required this.name,
    required this.quantity,
    required this.revenue,
    required this.orders,
  });

  factory TopProducts2.fromJson(Map<String, Object?> json) =>
      _$TopProducts2FromJson(json);

  final String name;
  final num quantity;
  final String revenue;
  final int orders;

  Map<String, Object?> toJson() => _$TopProducts2ToJson(this);
}
