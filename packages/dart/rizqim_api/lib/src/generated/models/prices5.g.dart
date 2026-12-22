// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices5 _$Prices5FromJson(Map<String, dynamic> json) => Prices5(
  channel: json['channel'] as String,
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  price: json['price'] as String?,
  isHidden: json['is_hidden'] as bool,
);

Map<String, dynamic> _$Prices5ToJson(Prices5 instance) => <String, dynamic>{
  'channel': instance.channel,
  'product_variant_id': instance.productVariantId,
  'price': instance.price,
  'is_hidden': instance.isHidden,
};
