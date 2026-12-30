// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period13.dart';
import 'products10.dart';
import 'combo_parts.dart';

part 'data293.g.dart';

@JsonSerializable()
class Data293 {
  const Data293({
    required this.period,
    required this.branchId,
    required this.sort,
    required this.products,
    required this.comboParts,
  });

  factory Data293.fromJson(Map<String, Object?> json) =>
      _$Data293FromJson(json);

  final Period13 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final String sort;
  final List<Products10> products;
  @JsonKey(name: 'combo_parts')
  final List<ComboParts> comboParts;

  Map<String, Object?> toJson() => _$Data293ToJson(this);
}
