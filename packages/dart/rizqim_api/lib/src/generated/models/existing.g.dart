// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'existing.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Existing _$ExistingFromJson(Map<String, dynamic> json) => Existing(
  productId: (json['product_id'] as num).toInt(),
  variantId: (json['variant_id'] as num?)?.toInt(),
  price: (json['price'] as num?)?.toInt(),
);

Map<String, dynamic> _$ExistingToJson(Existing instance) => <String, dynamic>{
  'product_id': instance.productId,
  'variant_id': instance.variantId,
  'price': instance.price,
};
