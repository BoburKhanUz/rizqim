// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'existing5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Existing5 _$Existing5FromJson(Map<String, dynamic> json) => Existing5(
  productId: (json['product_id'] as num).toInt(),
  variantId: (json['variant_id'] as num?)?.toInt(),
  price: (json['price'] as num?)?.toInt(),
);

Map<String, dynamic> _$Existing5ToJson(Existing5 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'variant_id': instance.variantId,
  'price': instance.price,
};
