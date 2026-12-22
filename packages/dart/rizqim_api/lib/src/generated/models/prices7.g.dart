// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices7 _$Prices7FromJson(Map<String, dynamic> json) => Prices7(
  channel: Channel3.fromJson(json['channel'] as String),
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  price: json['price'] as num?,
  isHidden: json['is_hidden'] as bool?,
);

Map<String, dynamic> _$Prices7ToJson(Prices7 instance) => <String, dynamic>{
  'channel': instance.channel,
  'product_variant_id': instance.productVariantId,
  'price': instance.price,
  'is_hidden': instance.isHidden,
};
