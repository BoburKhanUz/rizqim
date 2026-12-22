// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period12.dart';
import 'products10.dart';
import 'combo_parts.dart';

part 'data211.g.dart';

@JsonSerializable()
class Data211 {
  const Data211({
    required this.period,
    required this.branchId,
    required this.sort,
    required this.products,
    required this.comboParts,
  });

  factory Data211.fromJson(Map<String, Object?> json) =>
      _$Data211FromJson(json);

  final Period12 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final String sort;
  final List<Products10> products;
  @JsonKey(name: 'combo_parts')
  final List<ComboParts> comboParts;

  Map<String, Object?> toJson() => _$Data211ToJson(this);
}
