// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices6 _$Prices6FromJson(Map<String, dynamic> json) => Prices6(
  channel: json['channel'] as String,
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  price: json['price'] as String?,
  isHidden: json['is_hidden'] as bool,
);

Map<String, dynamic> _$Prices6ToJson(Prices6 instance) => <String, dynamic>{
  'channel': instance.channel,
  'product_variant_id': instance.productVariantId,
  'price': instance.price,
  'is_hidden': instance.isHidden,
};
