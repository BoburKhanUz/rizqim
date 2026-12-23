// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'batches4.g.dart';

@JsonSerializable()
class Batches4 {
  const Batches4({
    required this.productId,
    required this.productVariantId,
    required this.productName,
    required this.variantName,
    required this.batches,
  });

  factory Batches4.fromJson(Map<String, Object?> json) =>
      _$Batches4FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'product_variant_id')
  final int? productVariantId;
  @JsonKey(name: 'product_name')
  final String productName;
  @JsonKey(name: 'variant_name')
  final String? variantName;
  final int batches;

  Map<String, Object?> toJson() => _$Batches4ToJson(this);
}
