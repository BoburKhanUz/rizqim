// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'existing6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Existing6 _$Existing6FromJson(Map<String, dynamic> json) => Existing6(
  productId: (json['product_id'] as num).toInt(),
  variantId: (json['variant_id'] as num?)?.toInt(),
  price: (json['price'] as num?)?.toInt(),
);

Map<String, dynamic> _$Existing6ToJson(Existing6 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'variant_id': instance.variantId,
  'price': instance.price,
};
