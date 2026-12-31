// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'existing6.g.dart';

@JsonSerializable()
class Existing6 {
  const Existing6({
    required this.productId,
    required this.variantId,
    required this.price,
  });

  factory Existing6.fromJson(Map<String, Object?> json) =>
      _$Existing6FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'variant_id')
  final int? variantId;
  final int? price;

  Map<String, Object?> toJson() => _$Existing6ToJson(this);
}
