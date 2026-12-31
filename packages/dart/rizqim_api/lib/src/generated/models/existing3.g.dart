// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'existing3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Existing3 _$Existing3FromJson(Map<String, dynamic> json) => Existing3(
  productId: (json['product_id'] as num).toInt(),
  variantId: (json['variant_id'] as num?)?.toInt(),
  price: (json['price'] as num?)?.toInt(),
);

Map<String, dynamic> _$Existing3ToJson(Existing3 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'variant_id': instance.variantId,
  'price': instance.price,
};
