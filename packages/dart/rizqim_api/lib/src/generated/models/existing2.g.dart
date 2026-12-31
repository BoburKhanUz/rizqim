// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'existing2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Existing2 _$Existing2FromJson(Map<String, dynamic> json) => Existing2(
  productId: (json['product_id'] as num).toInt(),
  variantId: (json['variant_id'] as num?)?.toInt(),
  price: (json['price'] as num?)?.toInt(),
);

Map<String, dynamic> _$Existing2ToJson(Existing2 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'variant_id': instance.variantId,
  'price': instance.price,
};
