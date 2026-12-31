// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'existing4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Existing4 _$Existing4FromJson(Map<String, dynamic> json) => Existing4(
  productId: (json['product_id'] as num).toInt(),
  variantId: (json['variant_id'] as num?)?.toInt(),
  price: (json['price'] as num?)?.toInt(),
);

Map<String, dynamic> _$Existing4ToJson(Existing4 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'variant_id': instance.variantId,
  'price': instance.price,
};
