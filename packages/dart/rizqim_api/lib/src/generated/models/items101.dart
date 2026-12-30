// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_unit.dart';
import 'modifiers52.dart';
import 'combo_parts12.dart';

part 'items101.g.dart';

@JsonSerializable()
class Items101 {
  const Items101({
    required this.id,
    required this.productName,
    required this.variantName,
    required this.quantity,
    required this.unit,
    required this.unitPrice,
    required this.modifiers,
    required this.modifiersTotal,
    required this.totalPrice,
    required this.comboParts,
  });

  factory Items101.fromJson(Map<String, Object?> json) =>
      _$Items101FromJson(json);

  final int id;
  @JsonKey(name: 'product_name')
  final String productName;
  @JsonKey(name: 'variant_name')
  final String? variantName;
  final num quantity;
  final MenuUnit unit;
  @JsonKey(name: 'unit_price')
  final String unitPrice;
  final List<Modifiers52> modifiers;
  @JsonKey(name: 'modifiers_total')
  final String modifiersTotal;
  @JsonKey(name: 'total_price')
  final String totalPrice;
  @JsonKey(name: 'combo_parts')
  final List<ComboParts12>? comboParts;

  Map<String, Object?> toJson() => _$Items101ToJson(this);
}
