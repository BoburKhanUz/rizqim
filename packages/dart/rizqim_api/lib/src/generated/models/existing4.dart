// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'existing4.g.dart';

@JsonSerializable()
class Existing4 {
  const Existing4({
    required this.productId,
    required this.variantId,
    required this.price,
  });

  factory Existing4.fromJson(Map<String, Object?> json) =>
      _$Existing4FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'variant_id')
  final int? variantId;
  final int? price;

  Map<String, Object?> toJson() => _$Existing4ToJson(this);
}
