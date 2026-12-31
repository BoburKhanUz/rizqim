// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'existing5.g.dart';

@JsonSerializable()
class Existing5 {
  const Existing5({
    required this.productId,
    required this.variantId,
    required this.price,
  });

  factory Existing5.fromJson(Map<String, Object?> json) =>
      _$Existing5FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'variant_id')
  final int? variantId;
  final int? price;

  Map<String, Object?> toJson() => _$Existing5ToJson(this);
}
