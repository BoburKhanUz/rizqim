// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'products9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Products9 _$Products9FromJson(Map<String, dynamic> json) => Products9(
  productId: (json['product_id'] as num).toInt(),
  name: json['name'] as String,
  viewSessions: (json['view_sessions'] as num).toInt(),
  addToCartSessions: (json['add_to_cart_sessions'] as num).toInt(),
  orderedQuantity: json['ordered_quantity'] as num,
  cartRate: json['cart_rate'] as String?,
);

Map<String, dynamic> _$Products9ToJson(Products9 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'name': instance.name,
  'view_sessions': instance.viewSessions,
  'add_to_cart_sessions': instance.addToCartSessions,
  'ordered_quantity': instance.orderedQuantity,
  'cart_rate': instance.cartRate,
};
