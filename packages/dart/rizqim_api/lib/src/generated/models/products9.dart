// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'products9.g.dart';

@JsonSerializable()
class Products9 {
  const Products9({
    required this.productId,
    required this.name,
    required this.viewSessions,
    required this.addToCartSessions,
    required this.orderedQuantity,
    required this.cartRate,
  });

  factory Products9.fromJson(Map<String, Object?> json) =>
      _$Products9FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final String name;
  @JsonKey(name: 'view_sessions')
  final int viewSessions;
  @JsonKey(name: 'add_to_cart_sessions')
  final int addToCartSessions;
  @JsonKey(name: 'ordered_quantity')
  final num orderedQuantity;
  @JsonKey(name: 'cart_rate')
  final String? cartRate;

  Map<String, Object?> toJson() => _$Products9ToJson(this);
}
