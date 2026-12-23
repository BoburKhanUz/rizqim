// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dishes5.g.dart';

@JsonSerializable()
class Dishes5 {
  const Dishes5({
    required this.productId,
    required this.productVariantId,
    required this.productName,
    required this.variantName,
    required this.reason,
    required this.reasonLabel,
    required this.quantity,
    required this.unit,
    this.amount,
    this.amountPartial,
  });

  factory Dishes5.fromJson(Map<String, Object?> json) =>
      _$Dishes5FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'product_variant_id')
  final int? productVariantId;
  @JsonKey(name: 'product_name')
  final String? productName;
  @JsonKey(name: 'variant_name')
  final String? variantName;
  final String reason;
  @JsonKey(name: 'reason_label')
  final String reasonLabel;
  final String quantity;
  final String unit;
  final String? amount;
  @JsonKey(name: 'amount_partial')
  final bool? amountPartial;

  Map<String, Object?> toJson() => _$Dishes5ToJson(this);
}
